<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Throwable;

class ForgotPasswordController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | Display Password Recovery Page
    |--------------------------------------------------------------------------
    */

    public function create(): View
    {
        return view('auth.forgot-password');
    }


    /*
    |--------------------------------------------------------------------------
    | Send Password Reset Link
    |--------------------------------------------------------------------------
    */

    public function store(
        Request $request
    ): RedirectResponse
    {
        $validated = $request->validate([

            'email' => [
                'required',
                'string',
                'email',
                'max:255',
            ],

        ]);

        $email = Str::lower(
            trim($validated['email'])
        );

        $throttleKey = 'vtb-password-reset:'
            . hash('sha256', $email);

        /*
        |--------------------------------------------------------------------------
        | Generic Response To Prevent Account Enumeration
        |--------------------------------------------------------------------------
        */

        $message =
            'If an eligible account exists for this email address, a password reset link will be sent.';

        if (
            RateLimiter::tooManyAttempts(
                $throttleKey,
                3
            )
        ) {

            return back()->with(
                'success',
                $message
            );
        }

        RateLimiter::hit(
            $throttleKey,
            900
        );

        $user = User::query()
            ->where('email', $email)
            ->first();

        if (
            $user &&
            $user->isActive() &&
            $user->isCustomer() &&
            $user->hasPassword()
        ) {

            try {

                Password::sendResetLink([
                    'email' => $email,
                    'role' => User::ROLE_CUSTOMER,
                    'is_active' => true,
                ]);

            } catch (Throwable $exception) {

                report($exception);
            }
        }

        return back()->with(
            'success',
            $message
        );
    }
}