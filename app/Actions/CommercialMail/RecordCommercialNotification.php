<?php

namespace App\Actions\CommercialMail;

use App\Enums\CommercialNotificationStatus;
use App\Enums\CommercialNotificationType;
use App\Enums\OrderStatus;
use App\Enums\PlacementCreditStatus;
use App\Enums\VacancySource;
use App\Enums\VacancyStatus;
use App\Filament\Resources\ManualPlacements\ManualPlacementResource;
use App\Jobs\SendCommercialNotification;
use App\Models\Application;
use App\Models\CommercialNotification;
use App\Models\Order;
use App\Models\OrderOperation;
use App\Models\Payment;
use App\Models\Vacancy;
use App\Support\Commerce\ManualOrderMailRecipients;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class RecordCommercialNotification
{
    /** @return array{applicant: CommercialNotification, employer: CommercialNotification|null} */
    public function applicationAccepted(Application $application): array
    {
        $application->loadMissing(['vacancy.company.user']);
        $vacancy = $application->vacancy;
        $company = $vacancy->company;

        $applicant = $this->persist(
            logicalKey: "application:{$application->id}:received",
            type: CommercialNotificationType::ApplicationReceivedConfirmation,
            recipient: (string) $application->candidate_email,
            payload: [
                'candidate_name' => $application->candidate_name,
                'vacancy_title' => $vacancy->title,
                'company_name' => $company->name,
                'submitted_at' => $application->created_at?->toIso8601String() ?? now()->toIso8601String(),
                'account_applications_url' => $application->candidate_id === null ? null : route('account.applications'),
            ],
            application: $application,
        );

        $employerRecipient = collect([$company->email, $company->user?->email])
            ->first(fn (mixed $email): bool => is_string($email) && filter_var($email, FILTER_VALIDATE_EMAIL) !== false);

        $employer = $employerRecipient === null ? null : $this->persist(
            logicalKey: "application:{$application->id}:employer-notified",
            type: CommercialNotificationType::EmployerNewApplication,
            recipient: $employerRecipient,
            payload: [
                'candidate_name' => $application->candidate_name,
                'vacancy_title' => $vacancy->title,
                'company_name' => $company->name,
                'submitted_at' => $application->created_at?->toIso8601String() ?? now()->toIso8601String(),
            ],
            application: $application,
        );

        return compact('applicant', 'employer');
    }

    public function manualOrderCreated(Order $order): ?CommercialNotification
    {
        if (! $order->isManualPlacement()) {
            return null;
        }

        return $this->manualOrder($order, CommercialNotificationType::ManualOrderCreated);
    }

    public function manualCreditsReleased(Order $order): ?CommercialNotification
    {
        if (! $order->isManualPlacement() || $order->placement_credits_released_at === null) {
            return null;
        }

        return $this->manualOrder($order, CommercialNotificationType::ManualCreditsReleased);
    }

    private function manualOrder(Order $order, CommercialNotificationType $type): CommercialNotification
    {
        $order->loadMissing(['company', 'createdByStaff', 'orderItems']);
        $recipients = app(ManualOrderMailRecipients::class);
        $audience = $type === CommercialNotificationType::ManualOrderCreated
            ? $recipients->operations() : $recipients->creator($order);
        $recipient = $recipients->deliveryRecipient($audience);

        $notification = $this->persist(
            logicalKey: "order:{$order->id}:{$type->value}",
            type: $type,
            recipient: $recipient?->email ?? '',
            payload: [
                'audience_user_id' => $audience?->id,
                'recipient_user_id' => $recipient?->id,
                'company_name' => $order->company->name,
                'creator_name' => $order->createdByStaff?->name,
                'order_reference' => $order->order_number,
                'order_url' => ManualPlacementResource::getUrl('view', ['record' => $order], panel: 'dashboard'),
                'items' => $order->orderItems->map(fn ($item): array => [
                    'title' => $item->title_snapshot,
                    'quantity' => $item->quantity,
                    'credits_per_package' => $item->placement_quantity_snapshot,
                ])->values()->all(),
                'granted_quantity' => $type === CommercialNotificationType::ManualCreditsReleased
                    ? $order->placementCredits()->count() : 0,
            ],
            order: $order,
        );
        if ($notification->wasRecentlyCreated && $recipient === null) {
            $notification->update([
                'failure_category' => 'manual_recipient_unavailable',
                'failure_message' => 'Geen geverifieerde bevoegde ontvanger beschikbaar; controleer de ontvangerconfiguratie en accountrechten.',
            ]);
        }

        return $notification;
    }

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

    public function vacancySubmitted(Vacancy $vacancy): ?CommercialNotification
    {
        $vacancy->loadMissing(['company.user']);

        if ($vacancy->source !== VacancySource::Manual
            || $vacancy->status !== VacancyStatus::Pending
            || $vacancy->company?->user === null) {
            return null;
        }

        return $this->persist(
            logicalKey: "vacancy:{$vacancy->id}:submitted",
            type: CommercialNotificationType::VacancySubmissionConfirmation,
            recipient: (string) $vacancy->company->user->email,
            payload: [
                'purchaser_name' => $vacancy->company->user->name,
                'vacancy_title' => $vacancy->title,
                'company_name' => $vacancy->company->name,
                'submitted_at' => ($vacancy->updated_at ?? now())->toIso8601String(),
                'vacancy_status' => $vacancy->status->value,
                'vacancy_status_label' => $vacancy->status->getLabel(),
                'account_vacancies_url' => route('account.vacancies'),
            ],
            vacancy: $vacancy,
        );
    }

    public function vacancyPublished(Vacancy $vacancy): ?CommercialNotification
    {
        $vacancy->loadMissing(['company.user']);

        if ($vacancy->source !== VacancySource::Manual || $vacancy->company?->user === null) {
            return null;
        }

        $isPublic = Vacancy::query()
            ->publiclyVisible()
            ->whereKey($vacancy->id)
            ->whereHas('company', fn ($query) => $query->publiclyVisible())
            ->exists();

        if (! $isPublic) {
            return null;
        }

        return $this->persist(
            logicalKey: "vacancy:{$vacancy->id}:published",
            type: CommercialNotificationType::VacancyPublicationConfirmation,
            recipient: (string) $vacancy->company->user->email,
            payload: [
                'purchaser_name' => $vacancy->company->user->name,
                'vacancy_title' => $vacancy->title,
                'company_name' => $vacancy->company->name,
                'published_at' => $vacancy->published_at?->toIso8601String(),
                'vacancy_status' => $vacancy->status->value,
                'vacancy_status_label' => $vacancy->status->getLabel(),
                'public_vacancy_url' => route('vacancies.show', $vacancy),
                'account_vacancies_url' => route('account.vacancies'),
            ],
            vacancy: $vacancy,
        );
    }

    public function refundConfirmed(OrderOperation $operation): ?CommercialNotification
    {
        $operation->load(['order.user', 'order.placementCredits', 'payment']);
        $order = $operation->order;
        $payment = $operation->payment;

        if (! $operation->providerSucceeded()
            || $order === null
            || $payment === null
            || $operation->amount_cents !== $order->total_cents) {
            return null;
        }

        $credits = $order->placementCredits;

        return $this->persist(
            logicalKey: "order-operation:{$operation->id}:refund-confirmed",
            type: CommercialNotificationType::RefundConfirmation,
            recipient: (string) $order->user->email,
            payload: [
                'purchaser_name' => $order->user->name,
                'order_reference' => $order->order_number,
                'refund_kind' => 'full',
                'refund_amount_cents' => $operation->amount_cents,
                'currency' => $operation->currency,
                'payment_reference' => $payment->provider_payment_id,
                'refund_reference' => $operation->provider_reference,
                'confirmed_at' => ($operation->completed_at ?? now())->toIso8601String(),
                'placement_rights' => [
                    'reversed' => $credits->filter(fn ($credit): bool => $credit->status() === PlacementCreditStatus::Reversed)->count(),
                    'requires_review' => $credits->filter(fn ($credit): bool => $credit->status() === PlacementCreditStatus::RequiresReview)->count(),
                ],
                'order_url' => route('account.orders.show', $order),
            ],
            order: $order,
            payment: $payment,
            orderOperation: $operation,
        );
    }

    private function record(
        Order $order,
        CommercialNotificationType $type,
        ?Payment $payment = null,
    ): CommercialNotification {
        $order->loadMissing(['user', 'orderItems.vacancy', 'placementCredits']);

        return $this->persist(
            logicalKey: "order:{$order->id}:{$type->value}",
            type: $type,
            recipient: (string) $order->user->email,
            payload: $this->snapshot($order, $payment),
            order: $order,
            payment: $payment,
        );
    }

    /** @param array<string, mixed> $payload */
    private function persist(
        string $logicalKey,
        CommercialNotificationType $type,
        string $recipient,
        array $payload,
        ?Order $order = null,
        ?Payment $payment = null,
        ?Vacancy $vacancy = null,
        ?OrderOperation $orderOperation = null,
        ?Application $application = null,
    ): CommercialNotification {
        $validRecipient = filter_var($recipient, FILTER_VALIDATE_EMAIL) !== false;
        $notification = CommercialNotification::query()->firstOrCreate([
            'logical_key' => $logicalKey,
        ], [
            'order_id' => $order?->id,
            'payment_id' => $payment?->id,
            'vacancy_id' => $vacancy?->id,
            'order_operation_id' => $orderOperation?->id,
            'application_id' => $application?->id,
            'type' => $type,
            'recipient_email' => $recipient,
            'status' => $validRecipient
                ? CommercialNotificationStatus::Pending
                : CommercialNotificationStatus::PermanentlyFailed,
            'payload' => $payload,
            'failure_category' => $validRecipient ? null : 'invalid_recipient',
            'failure_message' => $validRecipient ? null : 'Het vastgelegde klantadres is ongeldig.',
        ]);

        if ($notification->wasRecentlyCreated
            && $notification->status !== CommercialNotificationStatus::PermanentlyFailed) {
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
