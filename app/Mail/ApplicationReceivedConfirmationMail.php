<?php

namespace App\Mail;

use App\Models\CommercialNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class ApplicationReceivedConfirmationMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public readonly CommercialNotification $commercialNotification) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Uw sollicitatie is ontvangen — Sales en Marketing Vacatures');
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.applications.received-confirmation',
            text: 'mail.applications.received-confirmation-text',
        );
    }
}
