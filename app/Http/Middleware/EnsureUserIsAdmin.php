<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserIsAdmin
{
    public function handle(
        Request $request,
        Closure $next
    ): Response
    {
        $user = $request->user();

        abort_unless(
            $user &&
            $user->isActive() &&
            $user->isAdmin() &&
            $user->hasVerifiedEmail(),
            403,
            'You are not authorized to access this area.'
        );

        $response = $next($request);

        $response->headers->set(
            'Cache-Control',
            'private, no-store, max-age=0'
        );

        $response->headers->set(
            'X-Robots-Tag',
            'noindex, nofollow'
        );

        return $response;
    }
}