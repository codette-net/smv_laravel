<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Notifications\Messages\MailMessage;

class VerifyEmailAddress extends VerifyEmail
{
    public function toMail($notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('auth.verification.subject'))
            ->greeting(__('auth.mail.greeting', ['name' => $notifiable->name]))
            ->line(__('auth.verification.intro'))
            ->action(__('auth.verification.action'), $this->verificationUrl($notifiable))
            ->line(__('auth.verification.expires', ['count' => config('auth.verification.expire', 60)]))
            ->line(__('auth.verification.ignore'))
            ->salutation(__('auth.mail.salutation'));
    }
}
