<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class ContactAcknowledgmentMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public readonly string $contactName) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Wij hebben uw bericht ontvangen — Sales en Marketing Vacatures');
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.contact-acknowledgment',
            text: 'mail.contact-acknowledgment-text',
        );
    }
}
