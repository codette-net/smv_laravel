<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum ManualPlacementStatus: string implements HasColor, HasLabel
{
    case Draft = 'draft';
    case InvoiceIssued = 'invoice_issued';
    case PaymentRecorded = 'payment_recorded';
    case Cancelled = 'cancelled';

    public function getLabel(): string
    {
        return match ($this) {
            self::Draft => 'Concept',
            self::InvoiceIssued => 'Factuur openstaand',
            self::PaymentRecorded => 'Betaling geregistreerd',
            self::Cancelled => 'Geannuleerd',
        };
    }

    public function getColor(): string|array|null
    {
        return match ($this) {
            self::Draft => 'gray',
            self::InvoiceIssued => 'warning',
            self::PaymentRecorded => 'success',
            self::Cancelled => 'danger',
        };
    }
}
