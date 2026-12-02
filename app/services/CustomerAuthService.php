<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Throwable;

class CustomerAuthService
{
    public function __construct(
        private CartService $cartService
    ) {}

    public function login(
        Request $request,
        User $user,
        bool $remember = false
    ): RedirectResponse
    {
        if (
            !$user->isActive() ||
            !$user->isCustomer()
        ) {
            throw ValidationException::withMessages([
                'email' => 'Unable to sign in to this account.',
            ]);
        }

        Auth::guard('web')->login($user, $remember);

        $request->session()->regenerate();

        try {

            $user->last_login_at = now();

            $user->save();

            $result = $this->cartService
                ->mergeGuestCart($user);

            if (!empty($result['warnings'])) {

                $request->session()->flash(
                    'cart_warnings',
                    $result['warnings']
                );
            }

        } catch (Throwable $exception) {

            report($exception);

            $request->session()->flash(
                'cart_merge_pending',
                true
            );

            $request->session()->flash(
                'cart_warnings',
                [
                    'Your guest shopping bag could not be merged. Please contact support if your items are missing.',
                ]
            );
        }

        if (!$user->hasVerifiedEmail()) {

            return redirect()
                ->route('verification.notice');
        }

        return redirect()
            ->route('account.index')
            ->with(
                'success',
                'Welcome to VTB, ' . $user->name . '.'
            );
    }
}