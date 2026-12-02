<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class CreatePasswordNotification extends Notification
{
    use Queueable;

    public function __construct(
        private readonly string $token
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $url = route(
            'account.security.password.create',
            ['token' => $this->token]
        );

        return (new MailMessage)

            ->subject('VTB — Confirm your password creation request')

            ->view('emails.create-password', [

                'name' => $notifiable->name,

                'creationUrl' => $url,

                'expiresIn' => 10,

            ]);
    }
}