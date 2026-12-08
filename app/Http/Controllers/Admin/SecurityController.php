<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\AccountSecurityService;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class SecurityController extends Controller
{
    public function index(Request $request): View
    {
        $admin = $request->user();

        $events = $admin->securityEvents()
            ->latest('id')
            ->limit(10)
            ->get();

        return view('admin.security.index', compact(
            'admin',
            'events'
        ));
    }

    public function updatePassword(
        Request $request,
        AccountSecurityService $securityService
    ): RedirectResponse {

        $validated = $request->validate([

            'current_password' => [
                'required',
                'string',
                'max:72',
                function ($attribute, $value, $fail) {

                    if (strlen($value) > 72) {
                        $fail('Invalid password.');
                    }

                },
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

        $key = 'vtb-admin-password:' . hash(
            'sha256',
            (string) $request->user()->getAuthIdentifier()
        );

        if (RateLimiter::tooManyAttempts($key, 5)) {

            throw ValidationException::withMessages([

                'current_password' =>
                    'Too many attempts. Please try again in '
                    . RateLimiter::availableIn($key)
                    . ' seconds.',

            ]);

        }

        RateLimiter::hit($key, 300);

        $securityService->changePassword(

            request: $request,

            currentPassword: $validated['current_password'],

            newPassword: $validated['password'],

            administrator: true

        );

        RateLimiter::clear($key);

        return redirect()
            ->route('admin.security.index')
            ->with(
                'success',
                'Password updated successfully. Other sessions have been signed out.'
            );
    }
}
