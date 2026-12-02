<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;

class AccountController extends Controller
{
    /**
     * Display the customer account dashboard.
     */
    public function index(Request $request): Response
    {
        $user = $request->user();

        abort_unless(
            $user &&
            $user->isActive() &&
            $user->isCustomer(),
            403
        );

        return response()
            ->view('account.index', [
                'user' => $user,
            ])
            ->header('Cache-Control', 'private, no-store')
            ->header('Referrer-Policy', 'no-referrer');
    }
}