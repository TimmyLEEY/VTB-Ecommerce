<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AuthController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | Administrator Login Page
    |--------------------------------------------------------------------------
    */

    public function create(): View
    {
        return view('admin.auth.login');
    }

    /*
    |--------------------------------------------------------------------------
    | Authenticate Administrator
    |--------------------------------------------------------------------------
    */

    public function store(
        Request $request
    ): RedirectResponse
    {
        $request->merge([
            'email' => Str::lower(
                trim((string) $request->input('email'))
            ),
        ]);

        $validated = $request->validate([

            'email' => [
                'required',
                'string',
                'email',
                'max:255',
            ],

            'password' => [
                'required',
                'string',
                'max:72',
                function ($attribute, $value, $fail) {

                    if (strlen($value) > 72) {

                        $fail('Invalid password.');

                    }

                },
            ],

        ]);

        /*
        |--------------------------------------------------------------------------
        | Login Rate Limiting
        |--------------------------------------------------------------------------
        */

        $throttleKey = 'vtb-admin-auth:' . hash(
            'sha256',
            $validated['email'] . '|' . $request->ip()
        );

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {

            $seconds = RateLimiter::availableIn(
                $throttleKey
            );

            throw ValidationException::withMessages([
                'email' =>
                    "Too many login attempts. Try again in {$seconds} seconds.",
            ]);

        }

        /*
        |--------------------------------------------------------------------------
        | Validate Credentials
        |--------------------------------------------------------------------------
        */

        $user = User::query()
            ->where('email', $validated['email'])
            ->first();

        $validPassword = false;

        if ($user && $user->hasPassword()) {

            $validPassword = Hash::check(
                $validated['password'],
                $user->password
            );

        }

        if (
            !$user ||
            !$validPassword ||
            !$user->isAdmin() ||
            !$user->isActive() ||
            !$user->hasVerifiedEmail()
        ) {

            RateLimiter::hit($throttleKey, 300);

            throw ValidationException::withMessages([
                'email' =>
                    'The provided credentials are incorrect.',
            ]);

        }

        /*
        |--------------------------------------------------------------------------
        | Upgrade Password Hash
        |--------------------------------------------------------------------------
        */

        if (Hash::needsRehash($user->password)) {

            $user->password = Hash::make(
                $validated['password']
            );

        }

        $user->last_login_at = now();

        $user->save();

        /*
        |--------------------------------------------------------------------------
        | Create Secure Administrator Session
        |--------------------------------------------------------------------------
        */

        Auth::guard('web')->login($user, false);

        $request->session()->regenerate();

        $request->session()->put([

            'security_version' =>
                (int) $user->security_version,

            'security_user_id' =>
                (string) $user->getAuthIdentifier(),

        ]);

        $request->session()->forget('url.intended');

        RateLimiter::clear($throttleKey);

        return redirect()
            ->route('admin.dashboard')
            ->with(
                'success',
                'Welcome back, ' . $user->name . '.'
            );
    }

    /*
    |--------------------------------------------------------------------------
    | Administrator Logout
    |--------------------------------------------------------------------------
    */

    public function destroy(
        Request $request
    ): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        return redirect()
            ->route('admin.login')
            ->with(
                'success',
                'You have been signed out securely.'
            );
    }
}
