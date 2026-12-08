<?php

namespace App\Services;

use App\Models\User;
use App\Models\AdminInvitation;
use App\Models\AdminActivityLog;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AdminManagementService
{
    private function lockOwner(Request $request): User
    {
        $owner = User::query()
            ->whereKey($request->user()->id)
            ->lockForUpdate()
            ->firstOrFail();

        abort_unless(
            $owner->isOwner()
            && $owner->isActive()
            && $owner->hasVerifiedEmail()
            && (int) $owner->security_version ===
                (int) $request->session()->get('security_version'),
            403
        );

        abort_if(
            \App\Models\RevokedSession::query()
                ->where(
                    'session_hash',
                    hash('sha256', $request->session()->getId())
                )
                ->exists(),
            401
        );

        return $owner;
    }

    private function validateAccess(array $data): void
    {
        if (!in_array(
            $data['admin_role'],
            [User::ADMIN_MANAGER, User::ADMIN_STAFF],
            true
        )) {
            throw ValidationException::withMessages([
                'admin_role' => 'Invalid administrator role.',
            ]);
        }

        foreach ($data['permissions'] ?? [] as $permission) {

            if (!array_key_exists(
                $permission,
                config('admin.permissions', [])
            )) {
                throw ValidationException::withMessages([
                    'permissions' => 'Invalid permission selected.',
                ]);
            }
        }
    }

    public function invite(
        Request $request,
        array $data
    ): bool {

        $this->validateAccess($data);

        $email = Str::lower(trim($data['email']));

        $token = Str::random(64);

        $invitation = DB::transaction(function () use (
            $request,
            $data,
            $email,
            $token
        ) {

            $owner = $this->lockOwner($request);

            if (User::query()->where('email', $email)->exists()) {

                throw ValidationException::withMessages([
                    'email' => 'An account already uses this email.',
                ]);
            }

            $invitation = AdminInvitation::query()
                ->where('email', $email)
                ->lockForUpdate()
                ->first();

            if ($invitation?->isPending()) {

                throw ValidationException::withMessages([
                    'email' => 'A pending invitation already exists.',
                ]);
            }

            $invitation ??= new AdminInvitation();

            $invitation->forceFill([
                'name' => $data['name'],
                'email' => $email,
                'admin_role' => $data['admin_role'],
                'permissions' => array_values(
                    array_unique($data['permissions'] ?? [])
                ),
                'token_hash' => hash('sha256', $token),
                'invited_by' => $owner->id,
                'expires_at' => now()->addHours(
                    config('admin.invitation_expiry_hours', 24)
                ),
                'accepted_at' => null,
                'cancelled_at' => null,
            ])->save();

            $this->log(
                $request,
                'administrator_invited',
                'Administrator invitation created.',
                null,
                [
                    'email' => $email,
                    'role' => $data['admin_role'],
                    'permissions' => $data['permissions'] ?? [],
                ]
            );

            return $invitation;

        }, 3);

        return $this->sendInvitation($invitation, $token);
    }

    private function sendInvitation(
        AdminInvitation $invitation,
        string $token
    ): bool {

        try {

            Mail::send(
                'emails.admin.invitation',
                [
                    'invitation' => $invitation,
                    'invitationUrl' => route(
                        'admin.invitation.show',
                        ['token' => $token]
                    ),
                ],
                function ($message) use ($invitation) {

                    $message->to($invitation->email)
                        ->subject('Your invitation to the VTB workspace');

                }
            );

            return true;

        } catch (\Throwable $exception) {

            report($exception);

            return false;
        }
    }

    public function resend(
        Request $request,
        int $invitationId
    ): bool {

        $token = Str::random(64);

        $invitation = DB::transaction(function () use (
            $request,
            $invitationId,
            $token
        ) {

            $owner = $this->lockOwner($request);

            $invitation = AdminInvitation::query()
                ->lockForUpdate()
                ->findOrFail($invitationId);

            abort_if(
                $invitation->accepted_at
                || $invitation->cancelled_at,
                422,
                'This invitation cannot be resent.'
            );

            abort_if(
                User::query()
                    ->where('email', $invitation->email)
                    ->exists(),
                422,
                'An account already exists.'
            );

            $invitation->forceFill([
                'token_hash' => hash('sha256', $token),
                'expires_at' => now()->addHours(
                    config('admin.invitation_expiry_hours', 24)
                ),
                'invited_by' => $owner->id,
            ])->save();

            $this->log(
                $request,
                'invitation_resent',
                'Administrator invitation resent.',
                null,
                ['email' => $invitation->email]
            );

            return $invitation;

        }, 3);

        return $this->sendInvitation($invitation, $token);
    }

    public function cancel(
        Request $request,
        int $invitationId
    ): void {

        DB::transaction(function () use (
            $request,
            $invitationId
        ) {

            $this->lockOwner($request);

            $invitation = AdminInvitation::query()
                ->lockForUpdate()
                ->findOrFail($invitationId);

            abort_if(
                $invitation->accepted_at
                || $invitation->cancelled_at,
                422
            );

            $invitation->forceFill([
                'cancelled_at' => now(),
            ])->save();

            $this->log(
                $request,
                'invitation_cancelled',
                'Administrator invitation cancelled.',
                null,
                ['email' => $invitation->email]
            );

        }, 3);
    }

    public function accept(
        Request $request,
        string $token,
        string $password
    ): void {

        DB::transaction(function () use (
            $request,
            $token,
            $password
        ) {

            $hash = hash('sha256', $token);

            $candidate = AdminInvitation::query()
                ->where('token_hash', $hash)
                ->firstOrFail();

            $owner = User::query()
                ->whereKey($candidate->invited_by)
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless(
                $owner->isOwner()
                && $owner->isActive()
                && $owner->hasVerifiedEmail(),
                403
            );

            $invitation = AdminInvitation::query()
                ->where('token_hash', $hash)
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless(
                $invitation->isPending()
                && $invitation->invited_by === $owner->id,
                410,
                'This invitation is no longer valid.'
            );

            $this->validateAccess([
                'admin_role' => $invitation->admin_role,
                'permissions' => $invitation->permissions,
            ]);

            if (User::query()
                ->where('email', $invitation->email)
                ->exists()
            ) {
                throw ValidationException::withMessages([
                    'password' => 'This email already has an account.',
                ]);
            }

            $user = new User();

            $user->forceFill([
                'name' => $invitation->name,
                'email' => $invitation->email,
                'password' => Hash::make($password),
                'role' => User::ROLE_ADMIN,
                'admin_role' => $invitation->admin_role,
                'admin_permissions' => $invitation->permissions,
                'email_verified_at' => now(),
                'password_changed_at' => now(),
                'security_version' => 1,
                'is_active' => true,
            ])->save();

            $invitation->forceFill([
                'accepted_at' => now(),
            ])->save();

            $this->log(
                $request,
                'invitation_accepted',
                'Administrator accepted their invitation.',
                $user,
                [],
                $user->id
            );

        }, 3);
    }

    private function lockTarget(int $userId): User
    {
        $target = User::query()
            ->whereKey($userId)
            ->where('role', User::ROLE_ADMIN)
            ->lockForUpdate()
            ->firstOrFail();

        abort_if(
            $target->isOwner(),
            403,
            'The store owner is protected.'
        );

        return $target;
    }

    public function update(
        Request $request,
        int $userId,
        array $data
    ): void {

        $this->validateAccess($data);

        DB::transaction(function () use (
            $request,
            $userId,
            $data
        ) {

            $this->lockOwner($request);

            $target = $this->lockTarget($userId);

            $previous = [
                'name' => $target->name,
                'role' => $target->admin_role,
                'permissions' => $target->admin_permissions,
            ];

            $target->forceFill([
                'name' => $data['name'],
                'admin_role' => $data['admin_role'],
                'admin_permissions' => array_values(
                    array_unique($data['permissions'] ?? [])
                ),
            ])->save();

            $this->invalidateSessions($target);

            $this->log(
                $request,
                'administrator_updated',
                'Administrator details and permissions updated.',
                $target,
                [
                    'previous' => $previous,
                    'new' => [
                        'name' => $target->name,
                        'role' => $target->admin_role,
                        'permissions' => $target->admin_permissions,
                    ],
                ]
            );

        }, 3);
    }

    public function setActive(
        Request $request,
        int $userId,
        bool $active
    ): void {

        DB::transaction(function () use (
            $request,
            $userId,
            $active
        ) {

            $this->lockOwner($request);

            $target = $this->lockTarget($userId);

            $target->forceFill([
                'is_active' => $active,
            ])->save();

            $this->invalidateSessions($target);

            $this->log(
                $request,
                $active
                    ? 'administrator_reactivated'
                    : 'administrator_suspended',
                $active
                    ? 'Administrator account reactivated.'
                    : 'Administrator account suspended.',
                $target
            );

        }, 3);
    }

    public function revokeSessions(
        Request $request,
        int $userId
    ): void {

        DB::transaction(function () use (
            $request,
            $userId
        ) {

            $this->lockOwner($request);

            $target = $this->lockTarget($userId);

            $this->invalidateSessions($target);

            $this->log(
                $request,
                'administrator_sessions_revoked',
                'All administrator sessions revoked.',
                $target
            );

        }, 3);
    }

    private function invalidateSessions(User $user): void
    {
        $user->forceFill([
            'security_version' =>
                (int) $user->security_version + 1,
            'remember_token' => Str::random(60),
        ])->save();

        Password::broker()->deleteToken($user);

        if (config('session.driver') === 'database') {

            DB::connection(config('session.connection'))
                ->table(config('session.table', 'sessions'))
                ->where('user_id', $user->id)
                ->delete();

        }
    }

    private function log(
        Request $request,
        string $action,
        string $description,
        ?User $target = null,
        array $metadata = [],
        ?int $actorId = null
    ): void {

        $log = new AdminActivityLog();

        $log->forceFill([
            'actor_id' => $actorId ?? $request->user()?->id,
            'target_user_id' => $target?->id,
            'action' => $action,
            'description' => $description,
            'metadata' => $metadata ?: null,
            'ip_address' => $request->ip(),
            'created_at' => now(),
        ])->save();
    }
}
