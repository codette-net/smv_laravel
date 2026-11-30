<?php

namespace App\Enums;

enum CommercialNotificationType: string
{
    case OrderConfirmation = 'order_confirmation';
    case PaymentConfirmation = 'payment_confirmation';

    public function label(): string
    {
        return match ($this) {
            self::OrderConfirmation => 'Bestelbevestiging',
            self::PaymentConfirmation => 'Betalingsbevestiging',
        };
    }
}
