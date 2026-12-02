<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;

class ResetPasswordNotification extends ResetPassword
{
    public function toMail($notifiable): MailMessage
    {
        $resetUrl = $this->resetUrl($notifiable);

        $broker = config('auth.defaults.passwords', 'users');

        return (new MailMessage)
            ->subject('VTB — Reset your password')
            ->view('emails.reset-password', [
                'name' => $notifiable->name,
                'resetUrl' => $resetUrl,
                'expiresIn' => config(
                    "auth.passwords.{$broker}.expire",
                    30
                ),
            ]);
    }
}