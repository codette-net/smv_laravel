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
            ? ['label' => 'Plaatsingsrechten vrijgegeven', 'variant' => 'success']
            : ['label' => 'Plaatsingsrechten niet vrijgegeven', 'variant' => 'neutral'];
    }

    /** @return array{label: string, variant: string}|null */
    public static function manualPlacementWorkflowStatus(Order $order): ?array
    {
        if (! $order->isManualPlacement()) {
            return null;
        }

        return match (true) {
            $order->manual_placement_status === ManualPlacementStatus::Cancelled => ['label' => 'Geannuleerd', 'variant' => 'danger'],
            $order->manual_placement_status === ManualPlacementStatus::PaymentRecorded => ['label' => 'Factuur betaald', 'variant' => 'success'],
            $order->manual_placement_status === ManualPlacementStatus::InvoiceIssued
                && $order->placement_credits_released_at !== null => ['label' => 'Plaatsingsrechten vrijgegeven', 'variant' => 'success'],
            $order->manual_placement_status === ManualPlacementStatus::InvoiceIssued => ['label' => 'Factuur geregistreerd / rechten nog vrijgeven', 'variant' => 'warning'],
            default => ['label' => 'Concept', 'variant' => 'neutral'],
        };
    }

    /** @return array{label: string, variant: string}|null */
    public static function manualPlacementInvoiceStatus(Order $order): ?array
    {
        if (! $order->isManualPlacement()) {
            return null;
        }

        return match (true) {
            $order->manual_placement_status === ManualPlacementStatus::Cancelled => ['label' => 'Geannuleerd', 'variant' => 'danger'],
            $order->manual_placement_status === ManualPlacementStatus::PaymentRecorded => ['label' => 'Factuur betaald', 'variant' => 'success'],
            $order->manual_placement_status === ManualPlacementStatus::InvoiceIssued
                && $order->placement_credits_released_at !== null => ['label' => 'Factuur geregistreerd', 'variant' => 'success'],
            $order->manual_placement_status === ManualPlacementStatus::InvoiceIssued => ['label' => 'Factuur geregistreerd / rechten nog vrijgeven', 'variant' => 'warning'],
            default => ['label' => 'Factuur nog registreren', 'variant' => 'warning'],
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

        if ($order->manual_placement_status === ManualPlacementStatus::Draft) {
            return $canIssueInvoice
                ? ['label' => 'Volgende stap: factuurgegevens registreren.', 'variant' => 'warning']
                : ['label' => 'Wacht op een beheerder die de factuurgegevens registreert.', 'variant' => 'warning'];
        }

        if ($order->placement_credits_released_at === null) {
            if ($canReleaseCredits && $canRecordPayment) {
                return ['label' => 'Volgende stappen: plaatsingsrechten vrijgeven en eventueel de externe betaling registreren.', 'variant' => 'warning'];
            }

            if ($canReleaseCredits) {
                return ['label' => 'Volgende stap: plaatsingsrechten vrijgeven.', 'variant' => 'warning'];
            }

            return ['label' => 'Wacht op een beheerder die de plaatsingsrechten vrijgeeft.'.($canRecordPayment ? ' Een ontvangen betaling kan afzonderlijk worden geregistreerd.' : ''), 'variant' => 'warning'];
        }

        if ($order->manual_placement_status === ManualPlacementStatus::PaymentRecorded) {
            return ['label' => 'Afgerond: factuur betaald en plaatsingsrechten vrijgegeven.', 'variant' => 'success'];
        }

        return $canRecordPayment
            ? ['label' => 'Plaatsingsrechten vrijgegeven. Registreer de externe betaling zodra die is ontvangen.', 'variant' => 'warning']
            : ['label' => 'Plaatsingsrechten vrijgegeven; betaling moet door een bevoegde beheerder worden geregistreerd.', 'variant' => 'warning'];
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
