<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AssignStoreOwner extends Command
{
    protected $signature = 'vtb:assign-owner';

    protected $description =
        'Designate the initial VTB store owner';

    public function handle(): int
    {
        $email = Str::lower(
            trim((string) $this->ask(
                'Existing administrator email'
            ))
        );

        $user = User::query()
            ->where('email', $email)
            ->where('role', User::ROLE_ADMIN)
            ->first();

        if (
            !$user
            || !$user->isActive()
            || !$user->hasVerifiedEmail()
            || !$user->hasPassword()
        ) {
            $this->error(
                'An active, verified administrator is required.'
            );

            return self::FAILURE;
        }

        $this->warn(
            'Owner accounts have full administrative privileges.'
        );

        if (!$this->confirm(
            "Designate {$user->email} as the initial store owner?",
            false
        )) {
            return self::FAILURE;
        }

        $assigned = DB::transaction(function () use ($user) {

            $admins = User::query()
                ->where('role', User::ROLE_ADMIN)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($admins->contains(
                fn ($admin) => $admin->isOwner()
            )) {
                return false;
            }

            $target = $admins->firstWhere(
                'id',
                $user->id
            );

            if (
                !$target
                || !$target->isActive()
                || !$target->hasVerifiedEmail()
                || !$target->hasPassword()
            ) {
                return false;
            }

            $target->forceFill([

                'admin_role' => User::ADMIN_OWNER,

                'security_version' =>
                    (int) $target->security_version + 1,

                'remember_token' => Str::random(60),

            ])->save();

            return true;

        }, 3);

        if (!$assigned) {

            $this->error(
                'Owner assignment refused. An owner may already exist.'
            );

            return self::FAILURE;
        }

        $this->info(
            'Store owner assigned successfully.'
        );

        $this->line(
            'Please sign in again to refresh your permissions.'
        );

        return self::SUCCESS;
    }
}
