<?php

namespace App\Enums;

enum CommercialNotificationType: string
{
    case OrderConfirmation = 'order_confirmation';
    case PaymentConfirmation = 'payment_confirmation';
    case VacancySubmissionConfirmation = 'vacancy_submission_confirmation';
    case VacancyPublicationConfirmation = 'vacancy_publication_confirmation';
    case RefundConfirmation = 'refund_confirmation';

    public function label(): string
    {
        return match ($this) {
            self::OrderConfirmation => 'Bestelbevestiging',
            self::PaymentConfirmation => 'Betalingsbevestiging',
            self::VacancySubmissionConfirmation => 'Bevestiging vacature-indiening',
            self::VacancyPublicationConfirmation => 'Publicatiebevestiging vacature',
            self::RefundConfirmation => 'Terugbetalingsbevestiging',
        };
    }
}
