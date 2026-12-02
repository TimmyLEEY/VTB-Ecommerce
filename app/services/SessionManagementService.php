<?php

namespace App\Services;

use App\Models\User;
use App\Models\RevokedSession;
use App\Models\AccountSecurityEvent;

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SessionManagementService
{
    public function __construct(

        private readonly DeviceDetectionService $deviceDetection,

        private readonly AccountSecurityService $securityService

    ) {}


    /**
     * Retrieve the customer's active database sessions.
     */
    public function getSessions(Request $request): array
    {
        $this->ensureDatabaseSessions();

        $user = $request->user();

        $currentSessionId = $request->session()->getId();

        $expiration = now()

            ->subMinutes(
                (int) config('session.lifetime', 120)
            )

            ->timestamp;

        $sessions = $this->sessionTable()

            ->where('user_id', $user->id)

            ->where('last_activity', '>=', $expiration)

            ->orderByDesc('last_activity')

            ->get([

                'id',

                'ip_address',

                'user_agent',

                'last_activity',

            ]);

        $revokedHashes = RevokedSession::query()

            ->where('user_id', $user->id)

            ->pluck('session_hash')

            ->flip();

        $devices = [];

        foreach ($sessions as $session) {

            $sessionHash = hash(
                'sha256',
                $session->id
            );

            if ($revokedHashes->has($sessionHash)) {

                continue;

            }

            $device = $this->deviceDetection
                ->detect($session->user_agent);

            $isCurrent = hash_equals(
                $currentSessionId,
                $session->id
            );

            $lastActivity = Carbon::createFromTimestamp(
                (int) $session->last_activity
            );

            $devices[] = [

                'session_hash' => $sessionHash,

                'platform' => $device['platform'],

                'browser' => $device['browser'],

                'device' => $device['device'],

                'label' => $device['label'],

                'ip_address' => $this->deviceDetection
                    ->maskIp($session->ip_address),

                'is_current' => $isCurrent,

                'last_activity' => $isCurrent

                    ? 'Active now'

                    : $lastActivity->diffForHumans(),

                'last_activity_at' =>
                    $lastActivity->toIso8601String(),

            ];

        }

        /*
         * The current session might not have been
         * persisted to the database yet.
         */

        $hasCurrent = collect($devices)
            ->contains('is_current', true);

        if (!$hasCurrent) {

            $device = $this->deviceDetection
                ->detect($request->userAgent());

            $devices[] = [

                'session_hash' => hash(
                    'sha256',
                    $currentSessionId
                ),

                'platform' => $device['platform'],

                'browser' => $device['browser'],

                'device' => $device['device'],

                'label' => $device['label'],

                'ip_address' => $this->deviceDetection
                    ->maskIp($request->ip()),

                'is_current' => true,

                'last_activity' => 'Active now',

                'last_activity_at' =>
                    now()->toIso8601String(),

            ];

        }

        return collect($devices)

            ->sortByDesc('is_current')

            ->values()

            ->all();
    }


    /**
     * Revoke an individual remote session.
     */
    public function revokeSession(
        Request $request,
        string $sessionHash
    ): void {

        $this->ensureDatabaseSessions();

        $userId = $request->user()->id;

        $currentSessionId = $request->session()->getId();

        $currentHash = hash(
            'sha256',
            $currentSessionId
        );

        if (hash_equals($currentHash, $sessionHash)) {

            throw ValidationException::withMessages([

                'session_hash' =>
                    'Use the normal sign-out option to end your current session.',

            ]);

        }

        $user = DB::transaction(function () use (

            $request,

            $userId,

            $sessionHash

        ) {

            $user = $this->lockCustomer(
                $request,
                $userId
            );

            $sessions = $this->sessionTable()

                ->where('user_id', $user->id)

                ->get([

                    'id',

                    'user_agent',

                    'ip_address',

                ]);

            $target = $sessions->first(

                fn ($session) => hash_equals(

                    hash('sha256', $session->id),

                    $sessionHash

                )

            );

            if (!$target) {

                throw ValidationException::withMessages([

                    'session_hash' =>
                        'This session is no longer available.',

                ]);

            }

            $this->registerRevocation(
                $user,
                $target->id
            );

            $this->sessionTable()

                ->where('user_id', $user->id)

                ->where('id', $target->id)

                ->delete();

            /*
             * Laravel uses one remember token per user.
             * Rotate it to prevent the revoked browser
             * from automatically authenticating again.
             */

            $user->forceFill([

                'remember_token' => Str::random(60),

            ])->save();

            $device = $this->deviceDetection
                ->detect($target->user_agent);

            $this->securityService->recordEvent(

                $request,

                $user,

                AccountSecurityEvent::SESSION_REVOKED,

                [

                    'device' => $device['label'],

                    'ip_address' => $this->deviceDetection
                        ->maskIp($target->ip_address),

                ]

            );

            return $user;

        }, 3);

        Auth::guard('web')->setUser($user);

        $this->clearRememberCookie();
    }


    /**
     * Revoke every session except the current one.
     */
    public function revokeOtherSessions(
        Request $request
    ): int {

        $this->ensureDatabaseSessions();

        $userId = $request->user()->id;

        $currentSessionId = $request->session()->getId();

        $result = DB::transaction(function () use (

            $request,

            $userId,

            $currentSessionId

        ) {

            $user = $this->lockCustomer(
                $request,
                $userId
            );

            $sessions = $this->sessionTable()

                ->where('user_id', $user->id)

                ->where('id', '!=', $currentSessionId)

                ->get(['id']);

            foreach ($sessions as $session) {

                $this->registerRevocation(
                    $user,
                    $session->id
                );

            }

            $count = $this->sessionTable()

                ->where('user_id', $user->id)

                ->where('id', '!=', $currentSessionId)

                ->delete();

            $user->forceFill([

                'security_version' =>
                    (int) $user->security_version + 1,

                'remember_token' => Str::random(60),

            ])->save();

            $this->securityService->recordEvent(

                $request,

                $user,

                AccountSecurityEvent::OTHER_SESSIONS_REVOKED,

                [

                    'sessions_removed' => $count,

                ]

            );

            return [

                'user' => $user,

                'count' => $count,

            ];

        }, 3);

        $user = $result['user'];

        Auth::guard('web')->setUser($user);

        $this->clearRememberCookie();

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

        return $result['count'];
    }


    /**
     * Persist a revoked session identifier.
     */
    private function registerRevocation(
        User $user,
        string $sessionId
    ): void {

        RevokedSession::updateOrCreate(

            [

                'session_hash' => hash(
                    'sha256',
                    $sessionId
                ),

            ],

            [

                'user_id' => $user->id,

                'revoked_at' => now(),

                'expires_at' => now()->addDays(30),

            ]

        );
    }


    /**
     * Lock and revalidate the authenticated customer.
     */
    private function lockCustomer(
        Request $request,
        int|string $userId
    ): User {

        $user = User::query()

            ->whereKey($userId)

            ->lockForUpdate()

            ->firstOrFail();

        abort_unless(

            $user->isActive()

            && $user->isCustomer()

            && $user->hasVerifiedEmail(),

            403

        );

        abort_unless(

            (int) $user->security_version ===

            (int) $request->session()
                ->get('security_version'),

            401,

            'Your session has expired.'

        );

        $revoked = RevokedSession::query()

            ->where(

                'session_hash',

                hash(
                    'sha256',
                    $request->session()->getId()
                )

            )

            ->exists();

        abort_if(
            $revoked,
            401,
            'Your session has expired.'
        );

        return $user;
    }


    /**
     * Remove the current browser's old remember cookie.
     */
    private function clearRememberCookie(): void
    {
        Cookie::queue(

            Cookie::forget(

                Auth::guard('web')->getRecallerName(),

                config('session.path', '/'),

                config('session.domain')

            )

        );
    }


    /**
     * Access the configured database session table.
     */
    private function sessionTable()
    {
        return DB::connection(
            config('session.connection')
        )->table(
            config('session.table', 'sessions')
        );
    }


    private function ensureDatabaseSessions(): void
    {
        abort_unless(

            config('session.driver') === 'database',

            503,

            'Device management is temporarily unavailable.'

        );
    }
}