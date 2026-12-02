<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\CustomerAuthService;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class LoginController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | Display Login Page
    |--------------------------------------------------------------------------
    */

    public function create(): View
    {
        return view('auth.login');
    }


    /*
    |--------------------------------------------------------------------------
    | Authenticate Customer
    |--------------------------------------------------------------------------
    */

    public function store(
        Request $request,
        CustomerAuthService $authService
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

            'remember' => [
                'nullable',
                'boolean',
            ],

        ]);

        $throttleKey = 'vtb-login:' . hash(
            'sha256',
            $validated['email'] . '|' . $request->ip()
        );

        if (
            RateLimiter::tooManyAttempts(
                $throttleKey,
                5
            )
        ) {

            $seconds = RateLimiter::availableIn(
                $throttleKey
            );

            throw ValidationException::withMessages([
                'email' =>
                    "Too many login attempts. Please try again in {$seconds} seconds.",
            ]);
        }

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
            !$user->isActive() ||
            !$user->isCustomer()
        ) {

            RateLimiter::hit(
                $throttleKey,
                60
            );

            throw ValidationException::withMessages([
                'email' =>
                    'The provided credentials are incorrect.',
            ]);
        }

        /*
        |--------------------------------------------------------------------------
        | Upgrade Password Hash When Necessary
        |--------------------------------------------------------------------------
        */

        if (
            Hash::needsRehash($user->password)
        ) {

            $user->password = Hash::make(
                $validated['password']
            );

            $user->save();
        }

        RateLimiter::clear($throttleKey);

        return $authService->login(
            $request,
            $user,
            $request->boolean('remember')
        );
    }


    /*
    |--------------------------------------------------------------------------
    | Logout Customer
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
            ->route('home')
            ->with(
                'success',
                'You have been signed out successfully.'
            );
    }
}