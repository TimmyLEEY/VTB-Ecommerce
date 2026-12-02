<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AccountSecurityNotification extends Notification
{
    use Queueable;

    public function __construct(
        private readonly string $event,
        private readonly string $device,
        private readonly string $ipAddress,
        private readonly string $occurredAt
    ) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $activity = match ($this->event) {

            'password_changed' => [
                'title' => 'Your password was changed.',
                'description' =>
                    'The password associated with your VTB account has been successfully updated.',
            ],

            'password_created' => [
                'title' => 'Your password was created.',
                'description' =>
                    'A new password has been created for your VTB account. You can now sign in using your email and password.',
            ],

            'password_reset' => [
                'title' => 'Your password was reset.',
                'description' =>
                    'The password recovery process for your VTB account has been completed.',
            ],

            'session_revoked' => [
                'title' => 'A device was signed out.',
                'description' =>
                    'A browser session associated with your VTB account has been remotely terminated.',
            ],

            'other_sessions_revoked' => [
                'title' => 'Other devices were signed out.',
                'description' =>
                    'Your other authenticated sessions have been invalidated.',
            ],

            default => [
                'title' => 'Account security update.',
                'description' =>
                    'A security-related change has been recorded on your VTB account.',
            ],

        };

        return (new MailMessage)

            ->subject('VTB Security Alert — ' . $activity['title'])

            ->view('emails.security-alert', [

                'name' => $notifiable->name,

                'activityTitle' => $activity['title'],

                'activityDescription' => $activity['description'],

                'device' => $this->device,

                'ipAddress' => $this->ipAddress,

                'occurredAt' => $this->occurredAt,

                'securityUrl' => route('account.security'),

            ]);
    }
}