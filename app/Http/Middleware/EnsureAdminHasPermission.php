<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdminHasPermission
{
    public function handle(
        Request $request,
        Closure $next,
        string $permission
    ): Response {

        $user = $request->user();

        abort_unless(

            $user
            && $user->hasAdminPermission($permission),

            403,

            'You do not have permission to access this module.'

        );

        return $next($request);
    }
}