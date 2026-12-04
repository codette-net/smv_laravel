<?php

namespace App\Actions\ManualPlacements;

use App\Enums\ManualPlacementStatus;
use App\Enums\OrderChannel;
use App\Models\Order;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class IssueManualInvoice
{
    public function execute(
        User $actor,
        Order $order,
        string $reference,
        CarbonInterface $invoiceDate,
        CarbonInterface $dueDate,
    ): Order {
        $this->authorize($actor);

        $reference = trim($reference);
        if ($reference === '') {
            throw new InvalidArgumentException('Een externe factuurreferentie is verplicht.');
        }

        if ($dueDate->lt($invoiceDate)) {
            throw new InvalidArgumentException('De vervaldatum mag niet voor de factuurdatum liggen.');
        }

        return DB::transaction(function () use ($actor, $order, $reference, $invoiceDate, $dueDate): Order {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);
            $this->ensureManualDraft($locked);

            $duplicate = Order::query()
                ->where('external_invoice_reference', $reference)
                ->where('id', '<>', $locked->id)
                ->exists();
            if ($duplicate) {
                throw new InvalidArgumentException('Deze externe factuurreferentie bestaat al.');
            }

            $locked->update([
                'manual_placement_status' => ManualPlacementStatus::InvoiceIssued,
                'external_invoice_reference' => $reference,
                'invoice_date' => $invoiceDate->toDateString(),
                'payment_due_date' => $dueDate->toDateString(),
                'invoice_issued_at' => now(),
                'invoice_issued_by_user_id' => $actor->id,
            ]);

            return $locked->fresh(['company', 'user', 'orderItems', 'manualPayments']);
        });
    }

    private function authorize(User $actor): void
    {
        if (! $actor->can('manual_placements.issue_invoice')) {
            throw new InvalidArgumentException('U mag geen factuurgegevens registreren.');
        }
    }

    private function ensureManualDraft(Order $order): void
    {
        if ($order->channel !== OrderChannel::ManualInvoice
            || $order->manual_placement_status !== ManualPlacementStatus::Draft) {
            throw new InvalidArgumentException('Alleen een concept handmatige plaatsing kan worden uitgegeven.');
        }
    }
}
