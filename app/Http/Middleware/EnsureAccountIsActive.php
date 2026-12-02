<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureAccountIsActive
{
    public function handle(
        Request $request,
        Closure $next
    ): Response
    {
        $user = $request->user();

        if ($user && !$user->isActive()) {

            Auth::guard('web')->logout();

            $request->session()->invalidate();

            $request->session()->regenerateToken();

            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Your account is currently unavailable.',
                ], 403);
            }

            return redirect()
                ->route('home')
                ->withErrors([
                    'account' => 'Your account is currently unavailable. Please contact customer support.',
                ]);
        }

        return $next($request);
    }
}