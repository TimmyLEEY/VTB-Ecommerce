<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class CreateAdmin extends Command
{
    protected $signature = 'vtb:create-admin';

    protected $description =
        'Securely create a VTB administrator account';

    public function handle(): int
    {
        $this->newLine();

        $this->info('VTB ADMINISTRATOR CREATION');

        $this->newLine();

        $name = trim(
            (string) $this->ask('Administrator name')
        );

        $email = Str::lower(
            trim(
                (string) $this->ask('Administrator email')
            )
        );

        $password = $this->secret(
            'Administrator password'
        );

        $confirmation = $this->secret(
            'Confirm password'
        );

        $validator = Validator::make([

            'name' => $name,

            'email' => $email,

            'password' => $password,

            'password_confirmation' => $confirmation,

        ], [

            'name' => [
                'required',
                'string',
                'max:255',
            ],

            'email' => [
                'required',
                'email',
                'max:255',
                'unique:users,email',
            ],

            'password' => [
                'required',
                'string',
                'min:12',
                'max:72',
                'confirmed',
                function ($attribute, $value, $fail) {

                    if (strlen($value) > 72) {

                        $fail(
                            'Password must not exceed 72 bytes.'
                        );

                    }

                },
            ],

        ]);

        if ($validator->fails()) {

            foreach ($validator->errors()->all() as $error) {

                $this->error($error);

            }

            return self::FAILURE;

        }

        $this->warn(
            'Only create an account for a trusted administrator.'
        );

        if (!$this->confirm(
            'Have you independently verified ownership of this email address?',
            false
        )) {

            $this->warn('Administrator creation cancelled.');

            return self::FAILURE;

        }

        if (!$this->confirm(
            'Create this administrator?',
            false
        )) {

            $this->warn('Administrator creation cancelled.');

            return self::FAILURE;

        }

        $user = new User();

        $user->forceFill([

            'name' => $name,

            'email' => $email,

            'password' => Hash::make($password),

            'role' => User::ROLE_ADMIN,

            'is_active' => true,

            'email_verified_at' => now(),

            'security_version' => 1,

            'password_changed_at' => now(),

        ]);

        $user->save();

        $this->newLine();

        $this->info(
            'Administrator created successfully.'
        );

        $this->table(

            ['Field', 'Value'],

            [
                ['Name', $user->name],
                ['Email', $user->email],
                ['Role', $user->role],
                ['Status', 'Active'],
            ]

        );

        $this->line(
            'Login URL: ' . url('/admin/login')
        );

        return self::SUCCESS;
    }
}
