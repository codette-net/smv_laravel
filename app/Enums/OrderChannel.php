<?php

namespace App\Enums;

enum OrderChannel: string
{
    case Stripe = 'stripe';
    case ManualInvoice = 'manual_invoice';
}
