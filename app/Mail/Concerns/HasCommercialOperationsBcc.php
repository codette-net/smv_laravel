<?php

namespace App\Mail\Concerns;

use Illuminate\Mail\Mailables\Address;

trait HasCommercialOperationsBcc
{
    /** @return list<Address> */
    private function operationsBcc(): array
    {
        if (! config('commercial_mail.operations_bcc.enabled')) {
            return [];
        }

        $email = config('commercial_mail.operations_bcc.email');
        if (! is_string($email)
            || filter_var($email, FILTER_VALIDATE_EMAIL) === false
            || strcasecmp($email, $this->commercialNotification->recipient_email) === 0) {
            return [];
        }

        return [new Address($email, 'SMV Operations')];
    }
}
