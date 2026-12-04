<?php

namespace App\Actions\ManualPlacements;

use App\Enums\ManualPlacementStatus;
use App\Enums\OrderChannel;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class CancelManualPlacement
{
    public function execute(User $actor, Order $order, string $reason): Order
    {
        if (! $actor->can('manual_placements.cancel')) {
            throw new InvalidArgumentException('U mag deze handmatige plaatsing niet annuleren.');
        }

        if (trim($reason) === '') {
            throw new InvalidArgumentException('Een annuleringsreden is verplicht.');
        }

        return DB::transaction(function () use ($actor, $order, $reason): Order {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);
            if ($locked->channel !== OrderChannel::ManualInvoice
                || ! in_array($locked->manual_placement_status, [ManualPlacementStatus::Draft, ManualPlacementStatus::InvoiceIssued], true)
                || $locked->placement_credits_released_at !== null
                || $locked->manualPayments()->exists()) {
                throw new InvalidArgumentException('Deze handmatige plaatsing kan niet veilig worden geannuleerd.');
            }

            $locked->update([
                'status' => OrderStatus::Cancelled,
                'manual_placement_status' => ManualPlacementStatus::Cancelled,
                'internal_commercial_note' => trim(($locked->internal_commercial_note ?? '')."\nGeannuleerd door {$actor->name}: ".trim($reason)),
            ]);

            return $locked->fresh();
        });
    }
}
