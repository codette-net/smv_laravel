<?php

namespace App\Enums;

enum CommercialNotificationStatus: string
{
    case Pending = 'pending';
    case Processing = 'processing';
    case Sent = 'sent';
    case RetryPending = 'retry_pending';
    case PermanentlyFailed = 'permanently_failed';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'In afwachting',
            self::Processing => 'Wordt verzonden',
            self::Sent => 'Verzonden',
            self::RetryPending => 'Nieuwe poging gepland',
            self::PermanentlyFailed => 'Definitief mislukt',
        };
    }
}
