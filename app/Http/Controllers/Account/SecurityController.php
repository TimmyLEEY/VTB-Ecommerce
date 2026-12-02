<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;

use App\Http\Requests\Account\UpdatePasswordRequest;
use App\Http\Requests\Account\CreatePasswordRequest;
use App\Http\Requests\Account\RequestPasswordCreationRequest;

use App\Services\AccountSecurityService;
use App\Services\PasswordCreationService;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use App\Services\SessionManagementService;

class SecurityController extends Controller
{
   public function __construct(

    private readonly AccountSecurityService $securityService,

    private readonly PasswordCreationService $passwordCreationService,

    private readonly SessionManagementService $sessionService

) {}


    /**
     * Display account security settings.
     */
   public function index(Request $request): Response
{
    $user = $request->user();

    abort_unless(

        $user->isActive()

        && $user->isCustomer()

        && $user->hasVerifiedEmail(),

        403

    );

    $securityEvents = $user->securityEvents()

        ->latest('created_at')

        ->latest('id')

        ->limit(10)

        ->get();

    $sessions = $this->sessionService
        ->getSessions($request);

    $otherSessionsCount = collect($sessions)

        ->where('is_current', false)

        ->count();

    return response()

        ->view('account.security', [

            'user' => $user,

            'securityEvents' => $securityEvents,

            'sessions' => $sessions,

            'otherSessionsCount' => $otherSessionsCount,

        ])

        ->header(
            'Cache-Control',
            'private, no-store, max-age=0'
        )

        ->header(
            'Referrer-Policy',
            'no-referrer'
        );
}

    /**
     * Change an existing password.
     */
    public function updatePassword(
        UpdatePasswordRequest $request
    ): RedirectResponse {

        $data = $request->validated();

        $this->securityService->changePassword(

            $request,

            $data['current_password'],

            $data['password']

        );

        return redirect()

            ->route('account.security')

            ->with(

                'success',

                'Your password has been updated successfully. Other devices have been signed out.'

            )

            ->header(
                'Cache-Control',
                'private, no-store'
            );
    }


    /**
     * Request password creation verification.
     */
    public function requestPasswordCreation(
        RequestPasswordCreationRequest $request
    ): RedirectResponse {

        $this->passwordCreationService
            ->requestCreation($request);

        return redirect()

            ->route('account.security')

            ->with(

                'success',

                'A verification link has been sent to your email. Open it in this browser within 10 minutes.'

            )

            ->header(
                'Cache-Control',
                'private, no-store'
            );
    }


    /**
     * Display the password creation form.
     */
    public function showCreatePassword(
        Request $request,
        string $token
    ): Response|RedirectResponse {

        try {

            $this->passwordCreationService
                ->validateToken($request, $token);

        } catch (ValidationException $exception) {

            return redirect()

                ->route('account.security')

                ->withErrors($exception->errors())

                ->header(
                    'Cache-Control',
                    'private, no-store'
                )

                ->header(
                    'Referrer-Policy',
                    'no-referrer'
                );

        }

        return response()

            ->view('account.create-password', [

                'user' => $request->user(),

                'token' => $token,

            ])

            ->header(
                'Cache-Control',
                'private, no-store, max-age=0'
            )

            ->header(
                'Referrer-Policy',
                'no-referrer'
            )

            ->header(
                'X-Robots-Tag',
                'noindex, nofollow'
            );
    }


    /**
     * Create the customer's first password.
     */
    public function storePassword(
        CreatePasswordRequest $request
    ): RedirectResponse {

        $data = $request->validated();

        $this->passwordCreationService
            ->createPassword(

                $request,

                $data['token'],

                $data['password']

            );

        return redirect()

            ->route('account.security')

            ->with(

                'success',

                'Your password has been created successfully. You can now sign in with Google or your email and password.'

            )

            ->header(
                'Cache-Control',
                'private, no-store'
            )

            ->header(
                'Referrer-Policy',
                'no-referrer'
            );
    }
}