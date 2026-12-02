<?php

namespace App\Services;

use App\Models\User;
use App\Models\PasswordCreationToken;
use App\Models\AccountSecurityEvent;
use App\Notifications\CreatePasswordNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PasswordCreationService
{
    public function __construct(
        private readonly AccountSecurityService $securityService
    ) {}


    /**
     * Request a password creation verification link.
     */
    public function requestCreation(Request $request): void
    {
        $userId = $request->user()->getAuthIdentifier();

        $rawToken = bin2hex(random_bytes(32));

        $tokenHash = hash('sha256', $rawToken);

        $sessionHash = hash(
            'sha256',
            $request->session()->getId()
        );

        $expectedVersion = (int) $request->session()
            ->get('security_version');

        $user = DB::transaction(function () use (
            $userId,
            $tokenHash,
            $sessionHash,
            $expectedVersion
        ) {

            $user = User::query()
                ->whereKey($userId)
                ->lockForUpdate()
                ->firstOrFail();

            $this->ensureEligible($user);

            abort_unless(
                (int) $user->security_version === $expectedVersion,
                401
            );

            PasswordCreationToken::updateOrCreate(

                [
                    'user_id' => $user->id,
                ],

                [

                    'token_hash' => $tokenHash,

                    'session_hash' => $sessionHash,

                    'security_version' => $expectedVersion,

                    'expires_at' => now()->addMinutes(10),

                ]

            );

            return $user;

        }, 3);

        try {

            $user->notify(
                new CreatePasswordNotification($rawToken)
            );

        } catch (\Throwable $exception) {

            PasswordCreationToken::query()
                ->where('user_id', $user->id)
                ->where('token_hash', $tokenHash)
                ->delete();

            throw ValidationException::withMessages([

                'password_creation' =>
                    'We could not send your verification email. Please try again later.',

            ]);

        }
    }


    /**
     * Check a password creation token without consuming it.
     */
    public function validateToken(
        Request $request,
        string $rawToken
    ): void {

        $user = $request->user();

        $this->ensureEligible($user);

        $token = PasswordCreationToken::query()
            ->where('user_id', $user->id)
            ->first();

        $this->ensureValidToken(
            $request,
            $user,
            $token,
            $rawToken
        );
    }


    /**
     * Create the customer's first password.
     */
    public function createPassword(
        Request $request,
        string $rawToken,
        string $password
    ): void {

        $userId = $request->user()->getAuthIdentifier();

        $user = DB::transaction(function () use (
            $request,
            $userId,
            $rawToken,
            $password
        ) {

            $user = User::query()
                ->whereKey($userId)
                ->lockForUpdate()
                ->firstOrFail();

            $this->ensureEligible($user);

            $token = PasswordCreationToken::query()
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->first();

            $this->ensureValidToken(
                $request,
                $user,
                $token,
                $rawToken
            );

            $user->forceFill([

                'password' => Hash::make($password),

                'password_changed_at' => now(),

                'security_version' =>
                    (int) $user->security_version + 1,

                'remember_token' => Str::random(60),

            ])->save();

            /*
             * Consume the verification token.
             */

            $token->delete();

            /*
             * Invalidate other database sessions.
             */

            if (config('session.driver') === 'database') {

                DB::connection(config('session.connection'))

                    ->table(
                        config('session.table', 'sessions')
                    )

                    ->where('user_id', $user->id)

                    ->where(
                        'id',
                        '!=',
                        $request->session()->getId()
                    )

                    ->delete();

            }

            /*
             * Record the security event.
             */

            $this->securityService->recordEvent(

                $request,

                $user,

                AccountSecurityEvent::PASSWORD_CREATED,

                [
                    'other_sessions_invalidated' => true,
                ]

            );

            return $user;

        }, 3);

        Auth::guard('web')->setUser($user);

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
     * Only eligible Google-only customers may proceed.
     */
    private function ensureEligible(User $user): void
    {
        abort_unless(

            $user->isActive()

            && $user->isCustomer()

            && $user->hasVerifiedEmail()

            && $user->hasGoogleAccount()

            && !$user->hasPassword(),

            403

        );
    }


    /**
     * Validate token, expiry, account and session binding.
     */
    private function ensureValidToken(
        Request $request,
        User $user,
        ?PasswordCreationToken $token,
        string $rawToken
    ): void {

        $validFormat = preg_match(
            '/\A[a-f0-9]{64}\z/',
            $rawToken
        ) === 1;

        $valid =

            $validFormat

            && $token !== null

            && !$token->hasExpired()

            && hash_equals(
                $token->token_hash,
                hash('sha256', $rawToken)
            )

            && hash_equals(
                $token->session_hash,
                hash(
                    'sha256',
                    $request->session()->getId()
                )
            )

            && (int) $token->security_version ===
                (int) $user->security_version

            && (int) $request->session()
                ->get('security_version') ===
                (int) $user->security_version;

        if (!$valid) {

            throw ValidationException::withMessages([

                'token' =>
                    'This verification link is invalid or expired. Please request a new link from Account Security.',

            ]);

        }
    }
}