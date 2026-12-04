<?php

namespace App\Actions\ManualPlacements;

use App\Enums\ManualPlacementStatus;
use App\Enums\OrderChannel;
use App\Models\ManualPayment;
use App\Models\Order;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class RecordManualPayment
{
    public function execute(
        User $actor,
        Order $order,
        CarbonInterface $paymentDate,
        int $amountCents,
        string $currency,
        string $externalReference,
        ?string $internalNote = null,
    ): ManualPayment {
        if (! $actor->can('manual_placements.record_payment')) {
            throw new InvalidArgumentException('U mag geen externe betalingen registreren.');
        }

        $externalReference = trim($externalReference);
        $currency = strtoupper(trim($currency));
        if ($amountCents < 1 || $externalReference === '' || ! preg_match('/^[A-Z]{3}$/', $currency)) {
            throw new InvalidArgumentException('Datum, bedrag, valuta en externe betalingsreferentie zijn verplicht.');
        }

        return DB::transaction(function () use ($actor, $order, $paymentDate, $amountCents, $currency, $externalReference, $internalNote): ManualPayment {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);
            if ($locked->channel !== OrderChannel::ManualInvoice) {
                throw new InvalidArgumentException('Alleen handmatige plaatsingen ondersteunen externe betalingsregistratie.');
            }

            if (! in_array($locked->manual_placement_status, [ManualPlacementStatus::InvoiceIssued, ManualPlacementStatus::PaymentRecorded], true)) {
                throw new InvalidArgumentException('Registreer eerst de externe factuur.');
            }

            if ($amountCents !== $locked->total_cents || $currency !== strtoupper($locked->currency)) {
                throw new InvalidArgumentException('Het ontvangen bedrag en de valuta moeten exact overeenkomen met de order-snapshot.');
            }

            $existingReference = ManualPayment::query()->where('external_reference', $externalReference)->lockForUpdate()->first();
            if ($existingReference !== null) {
                if ($existingReference->order_id !== $locked->id) {
                    throw new InvalidArgumentException('Deze externe betalingsreferentie is al aan een andere order gekoppeld.');
                }

                return $existingReference;
            }

            $existingPayment = $locked->manualPayments()->lockForUpdate()->first();
            if ($existingPayment !== null) {
                throw new InvalidArgumentException('Voor deze handmatige plaatsing is al een betaling geregistreerd.');
            }

            $payment = $locked->manualPayments()->create([
                'recorded_by_user_id' => $actor->id,
                'payment_date' => $paymentDate->toDateString(),
                'amount_cents' => $amountCents,
                'currency' => $currency,
                'external_reference' => $externalReference,
                'internal_note' => $internalNote,
            ]);

            $locked->update(['manual_placement_status' => ManualPlacementStatus::PaymentRecorded]);

            return $payment;
        });
    }
}
