<?php

namespace App\Services;

use App\Models\User;
use App\Models\AccountSecurityEvent;
use App\Notifications\AccountSecurityNotification;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AccountSecurityService
{
    /**
     * Change an existing account password.
     */
  public function changePassword(
    Request $request,
    string $currentPassword,
    string $newPassword,
    bool $administrator = false
): void {

        $userId = $request->user()->getAuthIdentifier();

        $expectedVersion = (int) $request->session()
            ->get('security_version');

        $sessionId = $request->session()->getId();

        $user = DB::transaction(function () use (

    $request,
    $userId,
    $expectedVersion,
    $sessionId,
    $currentPassword,
    $newPassword,
    $administrator

) {

            $user = User::query()
                ->whereKey($userId)
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless(

                $user->isActive()

               && (
    $administrator
        ? $user->isAdmin()
        : $user->isCustomer()
)

                && $user->hasVerifiedEmail()

                && $user->hasPassword(),

                403

            );

            abort_unless(

                (int) $user->security_version
                    === $expectedVersion,

                401,

                'Your session has expired.'

            );

            abort_if(

                \App\Models\RevokedSession::query()
                    ->where(
                        'session_hash',
                        hash('sha256', $sessionId)
                    )
                    ->exists(),

                401,

                'Your session has expired.'

            );

            if (!Hash::check(
                $currentPassword,
                $user->password
            )) {

                throw ValidationException::withMessages([

                    'current_password' =>
                        'Your current password is incorrect.',

                ]);

            }

            if (Hash::check(
                $newPassword,
                $user->password
            )) {

                throw ValidationException::withMessages([

                    'password' =>
                        'Please choose a different password.',

                ]);

            }

            $user->forceFill([

                'password' => Hash::make($newPassword),

                'password_changed_at' => now(),

                'security_version' =>
                    (int) $user->security_version + 1,

                'remember_token' => Str::random(60),

            ])->save();


            /*
             * Invalidate outstanding password reset tokens.
             */

            \Illuminate\Support\Facades\Password::broker()
                ->deleteToken($user);


            /*
             * Invalidate other authenticated sessions.
             */

            $this->deleteOtherSessions(
                $user,
                $sessionId
            );


            /*
             * Record the event and schedule its notification.
             */

            $this->recordEvent(

                $request,

                $user,

                AccountSecurityEvent::PASSWORD_CHANGED,

                [
                    'other_sessions_invalidated' => true,
                ]

            );

            return $user;

        }, 3);


        Auth::guard('web')->setUser($user);

        Cookie::queue(

            Cookie::forget(

                Auth::guard('web')->getRecallerName(),

                config('session.path', '/'),

                config('session.domain')

            )

        );

        $request->session()->regenerate(true);

        $request->session()->put([

            'security_version' =>
                (int) $user->security_version,

            'security_user_id' =>
                (string) $user->getAuthIdentifier(),

        ]);

        $request->session()->forget(
            'auth.password_confirmed_at'
        );
    }


    /**
     * Delete other database sessions.
     */
    private function deleteOtherSessions(
        User $user,
        string $currentSessionId
    ): void {

        if (config('session.driver') !== 'database') {

            return;

        }

        DB::connection(
            config('session.connection')
        )

            ->table(
                config('session.table', 'sessions')
            )

            ->where(
                'user_id',
                $user->getAuthIdentifier()
            )

            ->where(
                'id',
                '!=',
                $currentSessionId
            )

            ->delete();
    }


    /**
     * Record account security activity.
     */
    public function recordEvent(

        Request $request,

        User $user,

        string $event,

        array $metadata = []

    ): void {

        $userAgent = $request->userAgent();

        $securityEvent = $user->securityEvents()->create([

            'event' => $event,

            'ip_address' => $request->ip(),

            'user_agent' => $userAgent
                ? Str::limit($userAgent, 1000, '')
                : null,

            'metadata' => $metadata ?: null,

        ]);


        $notificationEvents = [

            AccountSecurityEvent::PASSWORD_CHANGED,

            AccountSecurityEvent::PASSWORD_CREATED,

            AccountSecurityEvent::PASSWORD_RESET,

            AccountSecurityEvent::SESSION_REVOKED,

            AccountSecurityEvent::OTHER_SESSIONS_REVOKED,

        ];

        if (!in_array(
            $event,
            $notificationEvents,
            true
        )) {

            return;

        }


        $deviceDetection = app(
            DeviceDetectionService::class
        );

        $device = $deviceDetection->detect($userAgent);

        $maskedIp = $deviceDetection->maskIp(
            $request->ip()
        );

        $occurredAt = $securityEvent->created_at

            ->copy()

            ->utc()

            ->format('M d, Y · H:i') . ' UTC';


        /*
         * Send only after a successful database commit.
         */

        DB::afterCommit(function () use (

            $user,

            $event,

            $device,

            $maskedIp,

            $occurredAt

        ) {

            try {

                $user->notify(

                    new AccountSecurityNotification(

                        event: $event,

                        device: $device['label'],

                        ipAddress: $maskedIp,

                        occurredAt: $occurredAt

                    )

                );

            } catch (\Throwable $exception) {

                /*
                 * Do not reverse a successful security
                 * operation because email delivery failed.
                 */

                report($exception);

            }

        });
    }
}