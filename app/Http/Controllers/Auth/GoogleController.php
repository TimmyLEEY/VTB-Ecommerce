<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\CustomerAuthService;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Socialite\Facades\Socialite;
use Throwable;

class GoogleController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | Redirect Customer To Google
    |--------------------------------------------------------------------------
    */

    public function redirect(): RedirectResponse
    {
        return Socialite::driver('google')
            ->scopes([
                'openid',
                'profile',
                'email',
            ])
            ->redirect();
    }


    /*
    |--------------------------------------------------------------------------
    | Process Google Authentication Callback
    |--------------------------------------------------------------------------
    */

    public function callback(
        Request $request,
        CustomerAuthService $authService
    ): RedirectResponse
    {
        if ($request->filled('error')) {

            $request->session()->forget('state');

            return redirect()
                ->route('login')
                ->withErrors([
                    'google' =>
                        'Google sign-in was cancelled or could not be completed.',
                ]);
        }

        try {

            /*
            |--------------------------------------------------------------------------
            | Retrieve Verified Google Identity
            |--------------------------------------------------------------------------
            |
            | Do not use stateless().
            | Socialite must validate the OAuth state.
            |
            */

            $googleUser = Socialite::driver('google')
                ->user();

            $googleId = (string) $googleUser->getId();

            $email = Str::lower(
                trim((string) $googleUser->getEmail())
            );

            $profile = $googleUser->getRaw();

            $emailVerified = (
                ($profile['email_verified'] ?? false) === true ||
                ($profile['verified_email'] ?? false) === true
            );

            if (
                !$googleId ||
                strlen($googleId) > 255 ||
                !filter_var($email, FILTER_VALIDATE_EMAIL) ||
                strlen($email) > 255 ||
                !$emailVerified
            ) {

                return redirect()
                    ->route('login')
                    ->withErrors([
                        'google' =>
                            'Google could not provide a verified email address.',
                    ]);
            }

            /*
            |--------------------------------------------------------------------------
            | Find Or Create Customer
            |--------------------------------------------------------------------------
            */

            $user = DB::transaction(function () use (
                $googleUser,
                $googleId,
                $email
            ) {

                $existingGoogleUser = User::query()
                    ->where('google_id', $googleId)
                    ->lockForUpdate()
                    ->first();

                if ($existingGoogleUser) {

                    if (
                        !$existingGoogleUser->isActive() ||
                        !$existingGoogleUser->isCustomer()
                    ) {

                        throw ValidationException::withMessages([
                            'google' =>
                                'Unable to sign in to this account.',
                        ]);
                    }

                    return $existingGoogleUser;
                }

                /*
                |--------------------------------------------------------------------------
                | Prevent Unauthorized Account Linking
                |--------------------------------------------------------------------------
                */

                $existingEmailUser = User::query()
                    ->where('email', $email)
                    ->lockForUpdate()
                    ->first();

                if ($existingEmailUser) {

                    throw ValidationException::withMessages([
                        'google' =>
                            'Google sign-in could not be completed. If you already have an account, sign in using your existing method.',
                    ]);
                }

                /*
                |--------------------------------------------------------------------------
                | Create New Google Customer
                |--------------------------------------------------------------------------
                */

                $user = new User();

                $name = trim(
                    (string) $googleUser->getName()
                );

                $user->name = Str::limit(
                    $name ?: 'VTB Customer',
                    100,
                    ''
                );

                $user->email = $email;

                $user->google_id = $googleId;

                $user->avatar = $googleUser->getAvatar();

                $user->password = null;

                $user->email_verified_at = now();

                $user->role = User::ROLE_CUSTOMER;

                $user->is_active = true;

                $user->save();

                return $user;

            }, 3);

            /*
            |--------------------------------------------------------------------------
            | Establish Customer Session
            |--------------------------------------------------------------------------
            */

            return $authService->login(
                $request,
                $user
            );

        } catch (ValidationException $exception) {

            return redirect()
                ->route('login')
                ->withErrors($exception->errors());

        } catch (Throwable $exception) {

            report($exception);

            return redirect()
                ->route('login')
                ->withErrors([
                    'google' =>
                        'Google sign-in is temporarily unavailable. Please try again.',
                ]);
        }
    }
}