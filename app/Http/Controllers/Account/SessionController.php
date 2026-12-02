<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;

use App\Http\Requests\Account\RevokeSessionRequest;
use App\Http\Requests\Account\RevokeSessionsRequest;

use App\Services\SessionManagementService;

use Illuminate\Http\RedirectResponse;

class SessionController extends Controller
{
    public function __construct(

        private readonly SessionManagementService $sessionService

    ) {}


    /**
     * Sign out an individual remote session.
     */
    public function destroy(
        RevokeSessionRequest $request
    ): RedirectResponse {

        $data = $request->validated();

        $this->sessionService->revokeSession(

            $request,

            $data['session_hash']

        );

        return redirect()

            ->route('account.security')

            ->with(

                'success',

                'The selected device has been signed out successfully.'

            )

            ->header(
                'Cache-Control',
                'private, no-store'
            );
    }


    /**
     * Sign out every other authenticated session.
     */
    public function destroyOthers(
        RevokeSessionsRequest $request
    ): RedirectResponse {

        $this->sessionService
            ->revokeOtherSessions($request);

        return redirect()

            ->route('account.security')

            ->with(

                'success',

                'All other sessions have been invalidated. Your current session remains active.'

            )

            ->header(
                'Cache-Control',
                'private, no-store'
            );
    }
}