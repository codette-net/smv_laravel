<?php

namespace App\Actions\Placements;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\PlacementCredit;
use Illuminate\Database\Eloquent\Collection;

class GrantPaidOrderPlacementCredits
{
    public function __construct(
        private readonly GrantOrderPlacementCredits $grant,
    ) {}

    /** @return Collection<int, PlacementCredit> */
    public function execute(Order $order): Collection
    {
        if ($order->status !== OrderStatus::Paid) {
            return new Collection;
        }

        return $this->grant->execute(
            $order,
            fn (Order $lockedOrder): bool => $lockedOrder->status === OrderStatus::Paid,
        );
    }
}
