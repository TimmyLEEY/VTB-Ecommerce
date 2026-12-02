<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;

use App\Models\User;
use App\Models\AccountSecurityEvent;
use App\Models\PasswordCreationToken;

use App\Services\AccountSecurityService;

use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\RedirectResponse;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;

use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;

class ResetPasswordController extends Controller
{
    public function __construct(

        private readonly AccountSecurityService $securityService

    ) {}


    /*
    |--------------------------------------------------------------------------
    | Display Password Reset Page
    |--------------------------------------------------------------------------
    */

    public function create(
        Request $request,
        string $token
    ): Response {

        $email = $request->query('email');

        return response()

            ->view('auth.reset-password', [

                'token' => $token,

                'email' => is_string($email)
                    ? $email
                    : '',

            ])

            ->header(
                'Cache-Control',
                'private, no-store, max-age=0'
            )

            ->header(
                'Referrer-Policy',
                'no-referrer'
            )

            ->header(
                'X-Robots-Tag',
                'noindex, nofollow'
            );
    }


    /*
    |--------------------------------------------------------------------------
    | Reset Customer Password
    |--------------------------------------------------------------------------
    */

    public function store(
        Request $request
    ): RedirectResponse {

        $validated = $request->validate([

            'token' => [

                'bail',

                'required',

                'string',

                'max:255',

            ],

            'email' => [

                'bail',

                'required',

                'string',

                'email',

                'max:255',

            ],

            'password' => [

                'bail',

                'required',

                'string',

                'confirmed',

                'max:72',

                PasswordRule::min(12)

                    ->letters()

                    ->numbers(),

                function ($attribute, $value, $fail) {

                    if (strlen($value) > 72) {

                        $fail(
                            'The password must not exceed 72 bytes.'
                        );

                    }

                },

            ],

            'user_id' => ['prohibited'],

            'role' => ['prohibited'],

            'security_version' => ['prohibited'],

        ]);


        $email = Str::lower(
            trim($validated['email'])
        );


        $status = DB::transaction(function () use (

            $request,

            $email,

            $validated

        ) {

            /*
            |--------------------------------------------------------------------------
            | Lock Customer Account
            |--------------------------------------------------------------------------
            */

            $user = User::query()

                ->where('email', $email)

                ->lockForUpdate()

                ->first();


            if (

                !$user ||

                !$user->isActive() ||

                !$user->isCustomer() ||

                !$user->hasPassword()

            ) {

                return null;

            }


            /*
            |--------------------------------------------------------------------------
            | Validate Password Reset Token
            |--------------------------------------------------------------------------
            */

            return Password::reset([

                'email' => $email,

                'password' =>
                    $validated['password'],

                'password_confirmation' =>
                    $validated['password'],

                'token' =>
                    $validated['token'],

                'role' =>
                    User::ROLE_CUSTOMER,

                'is_active' => true,

            ], function (

                User $user,

                string $password

            ) use ($request) {


                /*
                |--------------------------------------------------------------------------
                | Update Customer Credentials
                |--------------------------------------------------------------------------
                */

                $user->forceFill([

                    'password' =>
                        Hash::make($password),

                    'remember_token' =>
                        Str::random(60),

                    'security_version' =>
                        (int) $user->security_version + 1,

                    'password_changed_at' =>
                        now(),

                ])->save();


                /*
                |--------------------------------------------------------------------------
                | Invalidate Password Creation Tokens
                |--------------------------------------------------------------------------
                */

                PasswordCreationToken::query()

                    ->where('user_id', $user->id)

                    ->delete();


                /*
                |--------------------------------------------------------------------------
                | Invalidate Existing Database Sessions
                |--------------------------------------------------------------------------
                */

                if (
                    config('session.driver') === 'database'
                ) {

                    DB::connection(
                        config('session.connection')
                    )

                        ->table(
                            config('session.table', 'sessions')
                        )

                        ->where(
                            'user_id',
                            $user->id
                        )

                        ->delete();

                }


                /*
                |--------------------------------------------------------------------------
                | Record Security Activity
                |--------------------------------------------------------------------------
                */

                $this->securityService->recordEvent(

                    $request,

                    $user,

                    AccountSecurityEvent::PASSWORD_RESET,

                    [

                        'other_sessions_invalidated' => true,

                        'method' => 'email_recovery',

                    ]

                );


                /*
                |--------------------------------------------------------------------------
                | Dispatch Laravel Password Reset Event
                |--------------------------------------------------------------------------
                */

                DB::afterCommit(function () use ($user) {

                    try {

                        event(new PasswordReset($user));

                    } catch (\Throwable $exception) {

                        report($exception);

                    }

                });

            });

        }, 3);


        /*
        |--------------------------------------------------------------------------
        | Handle Invalid or Expired Reset Tokens
        |--------------------------------------------------------------------------
        */

        if ($status !== Password::PASSWORD_RESET) {

            throw ValidationException::withMessages([

                'email' =>
                    'This password reset link is invalid or has expired. Please request a new link.',

            ]);

        }


        /*
        |--------------------------------------------------------------------------
        | Clear Previous Remember-Me Cookie
        |--------------------------------------------------------------------------
        */

        Cookie::queue(

            Cookie::forget(

                Auth::guard('web')->getRecallerName(),

                config('session.path', '/'),

                config('session.domain')

            )

        );


        /*
        |--------------------------------------------------------------------------
        | Regenerate Guest Session
        |--------------------------------------------------------------------------
        */

        $request->session()->regenerate(true);

        $request->session()->regenerateToken();

        $request->session()->forget([

            'security_version',

            'security_user_id',

            'auth.password_confirmed_at',

        ]);


        /*
        |--------------------------------------------------------------------------
        | Redirect Customer to Login
        |--------------------------------------------------------------------------
        */

        return redirect()

            ->route('login')

            ->with(

                'success',

                'Your password has been reset successfully. Please sign in with your new password.'

            )

            ->header(
                'Cache-Control',
                'private, no-store'
            )

            ->header(
                'Referrer-Policy',
                'no-referrer'
            );
    }
}