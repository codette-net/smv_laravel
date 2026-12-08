<?php

namespace App\Mail;

use App\Enums\CommercialNotificationType;
use App\Models\CommercialNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class ManualOrderOperationalMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public readonly CommercialNotification $commercialNotification) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->commercialNotification->type === CommercialNotificationType::ManualOrderCreated
            ? 'Nieuwe handmatige bestelling — Sales en Marketing Vacatures'
            : 'Credits beschikbaar — Sales en Marketing Vacatures');
    }

    public function content(): Content
    {
        return new Content(view: 'mail.commercial.manual-order-operational', text: 'mail.commercial.manual-order-operational-text');
    }
}
