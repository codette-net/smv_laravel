<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;

class ResetAccountPassword extends ResetPassword
{
    public function toMail($notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('passwords.mail.subject'))
            ->greeting(__('auth.mail.greeting', ['name' => $notifiable->name]))
            ->line(__('passwords.mail.intro'))
            ->action(__('passwords.mail.action'), $this->resetUrl($notifiable))
            ->line(__('passwords.mail.expires', ['count' => config('auth.passwords.'.config('auth.defaults.passwords').'.expire')]))
            ->line(__('passwords.mail.ignore'))
            ->salutation(__('auth.mail.salutation'));
    }
}
