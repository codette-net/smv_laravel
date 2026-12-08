<?php

namespace App\Actions\ManualPlacements;

use App\Actions\CommercialMail\RecordCommercialNotification;
use App\Actions\Placements\GrantOrderPlacementCredits;
use App\Enums\ManualPlacementStatus;
use App\Enums\OrderChannel;
use App\Models\Order;
use App\Models\PlacementCredit;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use InvalidArgumentException;

class ReleaseManualPlacementCredits
{
    public function __construct(
        private readonly GrantOrderPlacementCredits $grant,
        private readonly RecordCommercialNotification $recordNotification,
    ) {}

    /** @return Collection<int, PlacementCredit> */
    public function execute(User $actor, Order $order): Collection
    {
        if (! $actor->can('manual_placements.release_credits')) {
            throw new InvalidArgumentException('U mag geen plaatsingsrechten vrijgeven.');
        }

        $credits = $this->grant->execute(
            $order,
            function (Order $locked): bool {
                if ($locked->channel !== OrderChannel::ManualInvoice) {
                    throw new InvalidArgumentException('Alleen handmatige plaatsingen kunnen hier worden vrijgegeven.');
                }

                if ($locked->manual_placement_status === ManualPlacementStatus::Cancelled) {
                    throw new InvalidArgumentException('Een geannuleerde plaatsing kan niet worden vrijgegeven.');
                }

                if ($locked->external_invoice_reference === null
                    || $locked->invoice_issued_at === null
                    || ! in_array($locked->manual_placement_status, [ManualPlacementStatus::InvoiceIssued, ManualPlacementStatus::PaymentRecorded], true)) {
                    throw new InvalidArgumentException('Registreer en bevestig eerst de externe factuur.');
                }

                return $locked->placement_credits_released_at === null;
            },
            $actor,
            function (Order $locked) use ($actor): void {
                $locked->update([
                    'placement_credits_released_at' => now(),
                    'placement_credits_released_by' => $actor->id,
                ]);
                $this->recordNotification->manualCreditsReleased($locked);
            },
        );

        if ($credits->isEmpty() && $order->fresh()->placement_credits_released_at !== null) {
            return $order->fresh()->placementCredits()->get();
        }

        return $credits;
    }
}
