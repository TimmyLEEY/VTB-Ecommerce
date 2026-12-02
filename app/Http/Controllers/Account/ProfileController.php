<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Http\Requests\Account\UpdateProfileRequest;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

class ProfileController extends Controller
{
    /**
     * Display the authenticated customer's profile.
     */
    public function index(Request $request): Response
    {
        $user = $request->user();

        abort_unless(
            $user
            && $user->isActive()
            && $user->isCustomer()
            && $user->hasVerifiedEmail(),
            403
        );

        return response()
            ->view('account.profile', [
                'user' => $user,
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
     * Update the authenticated customer's profile.
     */
    public function update(
        UpdateProfileRequest $request
    ): RedirectResponse {

        $validated = $request->validated();

        $userId = $request->user()->getKey();

        $updated = DB::transaction(
            function () use ($validated, $userId) {

                $user = User::query()
                    ->whereKey($userId)
                    ->lockForUpdate()
                    ->firstOrFail();

                abort_unless(
                    $user->isActive()
                    && $user->isCustomer()
                    && $user->hasVerifiedEmail(),
                    403
                );

                // Explicitly update permitted fields only.

                $user->name = $validated['name'];

                $user->phone = $validated['phone'] ?? null;

                if (!$user->isDirty()) {
                    return false;
                }

                $user->save();

                return true;

            },
            3
        );

        return redirect()
            ->route('account.profile')
            ->with(
                'success',
                $updated
                    ? 'Your profile has been updated successfully.'
                    : 'Your profile is already up to date.'
            )
            ->header(
                'Cache-Control',
                'private, no-store'
            );
    }
}