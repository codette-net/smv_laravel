<?php

namespace App\Mail;

use App\Models\CommercialNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;

class EmployerNewApplicationMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public readonly CommercialNotification $commercialNotification) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Nieuwe sollicitatie voor '.$this->commercialNotification->payload['vacancy_title']);
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.applications.employer-notification',
            text: 'mail.applications.employer-notification-text',
        );
    }

    /** @return list<Attachment> */
    public function attachments(): array
    {
        $path = $this->commercialNotification->application?->cv_path;

        if (! is_string($path) || ! Storage::disk('local')->exists($path)) {
            return [];
        }

        return [Attachment::fromStorageDisk('local', $path)->as('cv-'.basename($path))];
    }
}
