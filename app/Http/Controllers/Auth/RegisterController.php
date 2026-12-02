<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\CustomerAuthService;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;
use Throwable;

class RegisterController extends Controller
{
    public function create(): View
    {
        return view('auth.register');
    }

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

            'name' => [
                'required',
                'string',
                'min:2',
                'max:100',
            ],

            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                'unique:users,email',
            ],

            'phone' => [
                'nullable',
                'string',
                'max:30',
            ],

            'password' => [
                'required',
                'string',
                'max:72',
                'confirmed',
                Password::min(8)
                    ->letters()
                    ->numbers(),
                function ($attribute, $value, $fail) {
                    if (strlen($value) > 72) {
                        $fail('The password is too long.');
                    }
                },
            ],

            'terms' => [
                'required',
                'accepted',
            ],

        ]);

        $user = new User();

        $user->name = trim($validated['name']);

        $user->email = $validated['email'];

        $user->phone = $validated['phone'] ?? null;

        $user->password = Hash::make(
            $validated['password']
        );

        $user->role = User::ROLE_CUSTOMER;

        $user->is_active = true;

        $user->save();

        /*
        |--------------------------------------------------------------------------
        | Send Email Verification
        |--------------------------------------------------------------------------
        */

        try {

            event(new Registered($user));

        } catch (Throwable $exception) {

            report($exception);

            $request->session()->flash(
                'warning',
                'Your account was created, but we could not send your verification email. Please request another email.'
            );
        }

        return $authService->login(
            $request,
            $user
        );
    }
}