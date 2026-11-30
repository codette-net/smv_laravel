<?php

namespace App\Mail;

use App\Mail\Concerns\HasCommercialOperationsBcc;
use App\Models\CommercialNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class OrderConfirmationMail extends Mailable
{
    use HasCommercialOperationsBcc, Queueable, SerializesModels;

    public function __construct(public readonly CommercialNotification $commercialNotification) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Uw bestelling bij Sales en Marketing Vacatures',
            bcc: $this->operationsBcc(),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.commercial.order-confirmation',
            text: 'mail.commercial.order-confirmation-text',
        );
    }
}
