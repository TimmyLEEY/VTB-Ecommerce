<?php

namespace App\Listeners;

use App\Models\User;
use Illuminate\Auth\Events\Login;

class InitializeAuthenticatedSession
{
    public function handle(Login $event): void
    {
        if ($event->guard !== 'web') {
            return;
        }

        if (!$event->user instanceof User) {
            return;
        }

        if (!request()->hasSession()) {
            return;
        }

        request()->session()->put([

            'security_version' =>
                (int) $event->user->security_version,

            'security_user_id' =>
                (string) $event->user->getAuthIdentifier(),

        ]);
    }
}