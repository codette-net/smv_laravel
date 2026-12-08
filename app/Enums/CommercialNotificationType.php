<?php

namespace App\Enums;

enum CommercialNotificationType: string
{
    case ManualOrderCreated = 'manual_order_created';
    case ManualCreditsReleased = 'manual_credits_released';
    case OrderConfirmation = 'order_confirmation';
    case PaymentConfirmation = 'payment_confirmation';
    case VacancySubmissionConfirmation = 'vacancy_submission_confirmation';
    case VacancyPublicationConfirmation = 'vacancy_publication_confirmation';
    case RefundConfirmation = 'refund_confirmation';
    case ApplicationReceivedConfirmation = 'application_received_confirmation';
    case EmployerNewApplication = 'employer_new_application';

    public function label(): string
    {
        return match ($this) {
            self::ManualOrderCreated => 'Nieuwe handmatige bestelling',
            self::ManualCreditsReleased => 'Credits vrijgegeven voor Sales',
            self::OrderConfirmation => 'Bestelbevestiging',
            self::PaymentConfirmation => 'Betalingsbevestiging',
            self::VacancySubmissionConfirmation => 'Bevestiging vacature-indiening',
            self::VacancyPublicationConfirmation => 'Publicatiebevestiging vacature',
            self::RefundConfirmation => 'Terugbetalingsbevestiging',
            self::ApplicationReceivedConfirmation => 'Ontvangstbevestiging sollicitatie',
            self::EmployerNewApplication => 'Nieuwe sollicitatie voor werkgever',
        };
    }
}
