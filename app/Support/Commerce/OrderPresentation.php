<?php

namespace App\Support\Commerce;

use App\Enums\ManualPlacementStatus;
use App\Enums\OrderOperationStatus;
use App\Enums\OrderOperationType;
use App\Enums\PaymentStatus;
use App\Enums\PlacementCreditStatus;
use App\Models\Order;
use App\Models\User;

final class OrderPresentation
{
    /** @return array{label: string, variant: string} */
    public static function paymentStatus(Order $order): array
    {
        if ($order->isManualPlacement()) {
            return match ($order->manual_placement_status) {
                ManualPlacementStatus::PaymentRecorded => ['label' => 'Betaling geregistreerd', 'variant' => 'success'],
                ManualPlacementStatus::InvoiceIssued => ['label' => 'Factuur openstaand', 'variant' => 'warning'],
                ManualPlacementStatus::Cancelled => ['label' => 'Geannuleerd', 'variant' => 'danger'],
                default => ['label' => 'Nog niet uitgegeven', 'variant' => 'neutral'],
            };
        }

        $payment = $order->payments->sortByDesc('id')->first();
        $operation = $order->operations->sortByDesc('id')->first();

        $status = match ($payment?->status) {
            PaymentStatus::Open, PaymentStatus::Pending => ['label' => 'In afwachting', 'variant' => 'warning'],
            PaymentStatus::Paid => ['label' => 'Betaald', 'variant' => 'success'],
            PaymentStatus::Failed => ['label' => 'Mislukt', 'variant' => 'danger'],
            PaymentStatus::Cancelled => ['label' => 'Geannuleerd', 'variant' => 'danger'],
            PaymentStatus::Expired => ['label' => 'Verlopen', 'variant' => 'neutral'],
            PaymentStatus::Refunded => ['label' => 'Terugbetaald', 'variant' => 'info'],
            null => ['label' => 'Nog niet gestart', 'variant' => 'neutral'],
        };

        if ($operation?->type !== OrderOperationType::Refund) {
            return $status;
        }

        if ($operation->providerSucceeded()) {
            return ['label' => 'Terugbetaald', 'variant' => 'info'];
        }

        return match ($operation->status) {
            OrderOperationStatus::Requested, OrderOperationStatus::Pending => ['label' => 'Terugbetaling in behandeling', 'variant' => 'warning'],
            OrderOperationStatus::Failed => ['label' => 'Terugbetaling mislukt', 'variant' => 'danger'],
            OrderOperationStatus::RequiresReview => ['label' => 'Terugbetaling wordt gecontroleerd', 'variant' => 'warning'],
            default => $status,
        };
    }

    /** @return array{label: string, variant: string}|null */
    public static function manualPlacementReleaseStatus(Order $order): ?array
    {
        if (! $order->isManualPlacement()) {
            return null;
        }

        return $order->placement_credits_released_at !== null
            ? ['label' => 'Credits vrijgegeven', 'variant' => 'success']
            : ['label' => 'Credits niet vrijgegeven', 'variant' => 'neutral'];
    }

    /** @return array{label: string, variant: string}|null */
    public static function manualPlacementWorkflowStatus(Order $order): ?array
    {
        if (! $order->isManualPlacement()) {
            return null;
        }

        return match (true) {
            $order->manual_placement_status === ManualPlacementStatus::Cancelled => ['label' => 'Geannuleerd', 'variant' => 'danger'],
            $order->placement_credits_released_at === null
                && $order->manual_placement_status === ManualPlacementStatus::Draft => ['label' => 'Factuur registreren', 'variant' => 'warning'],
            $order->placement_credits_released_at === null => ['label' => 'Credits vrijgeven', 'variant' => 'warning'],
            $order->manual_placement_status === ManualPlacementStatus::PaymentRecorded => ['label' => 'Voltooid', 'variant' => 'success'],
            default => ['label' => 'Betaling openstaand', 'variant' => 'info'],
        };
    }

    /** @return array{label: string, variant: string}|null */
    public static function manualPlacementInvoiceStatus(Order $order): ?array
    {
        if (! $order->isManualPlacement()) {
            return null;
        }

        return match ($order->manual_placement_status) {
            ManualPlacementStatus::Cancelled => ['label' => 'Geannuleerd', 'variant' => 'danger'],
            ManualPlacementStatus::Draft => ['label' => 'Niet geregistreerd', 'variant' => 'warning'],
            ManualPlacementStatus::InvoiceIssued => ['label' => 'Factuur geregistreerd', 'variant' => 'info'],
            ManualPlacementStatus::PaymentRecorded => ['label' => 'Betaling geregistreerd', 'variant' => 'success'],
        };
    }

    /** @return array{label: string, variant: string}|null */
    public static function manualPlacementNextAction(Order $order, ?User $actor = null): ?array
    {
        if (! $order->isManualPlacement()) {
            return null;
        }

        $canIssueInvoice = $actor?->can('manual_placements.issue_invoice') ?? false;
        $canReleaseCredits = $actor?->can('manual_placements.release_credits') ?? false;
        $canRecordPayment = $actor?->can('manual_placements.record_payment') ?? false;

        if ($order->manual_placement_status === ManualPlacementStatus::Cancelled) {
            return ['label' => 'Geen verdere actie: plaatsing geannuleerd.', 'variant' => 'danger'];
        }

        if ($order->placement_credits_released_at === null) {
            if (! $canReleaseCredits) {
                return ['label' => 'De bestelling is aangemaakt. Een beheerder moet de factuur registreren en de credits vrijgeven. Je kunt alvast een vacature als concept voorbereiden.', 'variant' => 'warning'];
            }

            if ($order->manual_placement_status === ManualPlacementStatus::Draft) {
                return $canIssueInvoice
                    ? ['label' => 'Volgende stap: registreer de factuur en geef daarna de credits vrij.', 'variant' => 'warning']
                    : ['label' => 'Registreer eerst de factuur voordat je credits vrijgeeft.', 'variant' => 'warning'];
            }

            if ($canReleaseCredits && $canRecordPayment) {
                return ['label' => 'Volgende stap: geef credits vrij. Externe betaling kan afzonderlijk worden geregistreerd.', 'variant' => 'warning'];
            }

            if ($canReleaseCredits) {
                return ['label' => 'Volgende stap: geef credits vrij.', 'variant' => 'warning'];
            }

            return ['label' => 'Wacht op een beheerder die de credits vrijgeeft.'.($canRecordPayment ? ' Een ontvangen betaling kan afzonderlijk worden geregistreerd.' : ''), 'variant' => 'warning'];
        }

        if ($order->manual_placement_status === ManualPlacementStatus::PaymentRecorded) {
            return ['label' => 'Afgerond: betaling geregistreerd en credits vrijgegeven.', 'variant' => 'success'];
        }

        return $canRecordPayment
            ? ['label' => 'Credits zijn vrijgegeven. Registreer de externe betaling zodra die is ontvangen.', 'variant' => 'warning']
            : ['label' => 'Credits zijn vrijgegeven; een beheerder registreert de externe betaling zodra die is ontvangen.', 'variant' => 'warning'];
    }

    public static function requiresPlacementReview(Order $order): bool
    {
        return $order->placementCredits
            ->contains(fn ($credit): bool => $credit->status() === PlacementCreditStatus::RequiresReview);
    }

    public static function placementReviewLabel(Order $order): ?string
    {
        return self::requiresPlacementReview($order)
            ? 'Plaatsing: handmatige controle door SMV nodig'
            : null;
    }
}
