<?php

namespace App\Actions\CommercialMail;

use App\Enums\CommercialNotificationStatus;
use App\Enums\CommercialNotificationType;
use App\Enums\OrderStatus;
use App\Enums\PlacementCreditStatus;
use App\Jobs\SendCommercialNotification;
use App\Models\CommercialNotification;
use App\Models\Order;
use App\Models\Payment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class RecordCommercialNotification
{
    public function orderCreated(Order $order): ?CommercialNotification
    {
        if (! in_array($order->status, [OrderStatus::Pending, OrderStatus::PendingPayment], true)) {
            return null;
        }

        return $this->record($order, CommercialNotificationType::OrderConfirmation);
    }

    public function paymentConfirmed(Payment $payment): CommercialNotification
    {
        return $this->record(
            $payment->order()->firstOrFail(),
            CommercialNotificationType::PaymentConfirmation,
            $payment,
        );
    }

    private function record(
        Order $order,
        CommercialNotificationType $type,
        ?Payment $payment = null,
    ): CommercialNotification {
        $order->loadMissing(['user', 'orderItems.vacancy', 'placementCredits']);
        $recipient = (string) $order->user->email;
        $validRecipient = filter_var($recipient, FILTER_VALIDATE_EMAIL) !== false;

        $notification = CommercialNotification::query()->firstOrCreate([
            'logical_key' => "order:{$order->id}:{$type->value}",
        ], [
            'order_id' => $order->id,
            'payment_id' => $payment?->id,
            'type' => $type,
            'recipient_email' => $recipient,
            'status' => $validRecipient
                ? CommercialNotificationStatus::Pending
                : CommercialNotificationStatus::PermanentlyFailed,
            'payload' => $this->snapshot($order, $payment),
            'failure_category' => $validRecipient ? null : 'invalid_recipient',
            'failure_message' => $validRecipient ? null : 'Het vastgelegde klantadres is ongeldig.',
        ]);

        if ($notification->status !== CommercialNotificationStatus::PermanentlyFailed) {
            DB::afterCommit(function () use ($notification): void {
                try {
                    SendCommercialNotification::dispatch($notification->id)
                        ->onQueue((string) config('commercial_mail.queue'));
                } catch (\Throwable $exception) {
                    Log::error('Commercial mail dispatch failed; durable intent remains pending.', [
                        'commercial_notification_id' => $notification->id,
                        'exception' => $exception::class,
                    ]);
                }
            });
        }

        return $notification;
    }

    /** @return array<string, mixed> */
    private function snapshot(Order $order, ?Payment $payment): array
    {
        $credits = $order->placementCredits;

        return [
            'order_reference' => $order->order_number,
            'purchaser_name' => $order->user->name,
            'order_status' => $order->status->value,
            'order_status_label' => $order->status->getLabel(),
            'subtotal_cents' => $order->subtotal_cents,
            'vat_cents' => $order->vat_cents,
            'total_cents' => $order->total_cents,
            'currency' => $order->currency,
            'vat_rate_basis_points' => $order->vat_rate_basis_points,
            'payment_amount_cents' => $payment?->amount_cents,
            'payment_currency' => $payment?->currency,
            'items' => $order->orderItems->map(fn ($item): array => [
                'title' => $item->title_snapshot,
                'quantity' => $item->quantity,
                'price_cents' => $item->price_cents,
                'subtotal_cents' => $item->subtotal_cents,
                'vat_cents' => $item->vat_cents,
                'total_cents' => $item->total_cents,
                'vat_rate_basis_points' => $item->vat_rate_basis_points,
                'vacancy_title' => $item->vacancy?->title,
            ])->values()->all(),
            'placement_rights' => [
                'available' => $credits->filter(fn ($credit): bool => $credit->status() === PlacementCreditStatus::Available)->count(),
                'assigned' => $credits->filter(fn ($credit): bool => in_array($credit->status(), [PlacementCreditStatus::Allocated, PlacementCreditStatus::Scheduled], true))->count(),
                'active' => $credits->filter(fn ($credit): bool => $credit->status() === PlacementCreditStatus::Active)->count(),
            ],
        ];
    }
}
