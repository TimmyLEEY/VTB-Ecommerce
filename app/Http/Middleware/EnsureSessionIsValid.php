<?php

namespace App\Http\Middleware;

use App\Models\RevokedSession;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureSessionIsValid
{
    public function handle(
        Request $request,
        Closure $next
    ): Response {

        /*
         * Check revocation before resolving the authenticated
         * user, including remember-me authentication.
         */

        $sessionHash = hash(
            'sha256',
            $request->session()->getId()
        );

        $isRevoked = RevokedSession::query()
            ->where('session_hash', $sessionHash)
            ->exists();

        if ($isRevoked) {

            return $this->terminateSession($request);

        }

        $user = $request->user();

        if (!$user) {

            return $next($request);

        }

        $sessionVersion = $request->session()
            ->get('security_version');

        $sessionUserId = $request->session()
            ->get('security_user_id');

        $currentVersion = (int) $user->security_version;

        $validSession =

            $sessionVersion !== null

            && (int) $sessionVersion === $currentVersion

            && (string) $sessionUserId ===
                (string) $user->getAuthIdentifier();

        if (!$validSession) {

            return $this->terminateSession($request);

        }

        return $next($request);
    }


    private function terminateSession(
        Request $request
    ): Response {

        Auth::guard('web')->logoutCurrentDevice();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        if ($request->expectsJson()) {

            return response()->json([

                'success' => false,

                'message' =>
                    'Your session has expired. Please sign in again.',

            ], 401)->header(
                'Cache-Control',
                'private, no-store'
            );

        }

        return redirect()

            ->route('login')

            ->with(

                'warning',

                'For your security, please sign in again.'

            )

            ->header(
                'Cache-Control',
                'private, no-store'
            );
    }
}