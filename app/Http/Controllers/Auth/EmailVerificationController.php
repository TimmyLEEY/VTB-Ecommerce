<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Throwable;

class EmailVerificationController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | Display Email Verification Page
    |--------------------------------------------------------------------------
    */

    public function notice(
        Request $request
    ): View|RedirectResponse
    {
        if ($request->user()->hasVerifiedEmail()) {

            return redirect()
                ->route('account.index');
        }

        return view('auth.verify-email');
    }


    /*
    |--------------------------------------------------------------------------
    | Verify Customer Email
    |--------------------------------------------------------------------------
    */

    public function verify(
        EmailVerificationRequest $request
    ): RedirectResponse
    {
        $request->fulfill();

        return redirect()
            ->route('account.index')
            ->with(
                'success',
                'Your email address has been verified successfully.'
            );
    }


    /*
    |--------------------------------------------------------------------------
    | Resend Verification Email
    |--------------------------------------------------------------------------
    */

    public function send(
        Request $request
    ): RedirectResponse
    {
        if ($request->user()->hasVerifiedEmail()) {

            return redirect()
                ->route('account.index');
        }

        try {

            $request->user()
                ->sendEmailVerificationNotification();

        } catch (Throwable $exception) {

            report($exception);

            return back()->withErrors([
                'email' =>
                    'Unable to send verification email. Please try again later.',
            ]);
        }

        return back()->with(
            'success',
            'A new verification link has been sent to your email address.'
        );
    }
}