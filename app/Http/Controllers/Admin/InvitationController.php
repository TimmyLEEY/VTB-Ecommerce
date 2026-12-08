<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminInvitation;
use App\Services\AdminManagementService;
use Illuminate\Http\Request;

class InvitationController extends Controller
{
    public function show(Request $request, string $token)
    {
        $invitation = AdminInvitation::query()
            ->where('token_hash', hash('sha256', $token))
            ->firstOrFail();

        abort_unless(
            $invitation->isPending(),
            410,
            'This invitation has expired or is no longer valid.'
        );

        $request->session()->put(
            'admin_invitation_token',
            $token
        );

        return redirect()
            ->route('admin.invitation.create')
            ->header('Referrer-Policy', 'no-referrer')
            ->header('Cache-Control', 'private, no-store');
    }

    public function create(Request $request)
    {
        $token = $request->session()->get(
            'admin_invitation_token'
        );

        abort_unless(is_string($token), 404);

        $invitation = AdminInvitation::query()
            ->where('token_hash', hash('sha256', $token))
            ->firstOrFail();

        abort_unless($invitation->isPending(), 410);

        return response()
            ->view('admin.auth.invitation', compact('invitation'))
            ->header('Referrer-Policy', 'no-referrer')
            ->header('Cache-Control', 'private, no-store')
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function store(
        Request $request,
        AdminManagementService $service
    ) {

        $token = $request->session()->get(
            'admin_invitation_token'
        );

        abort_unless(is_string($token), 404);

        $validated = $request->validate([

            'password' => [
                'required',
                'string',
                'min:12',
                'max:72',
                'confirmed',
                function ($attribute, $value, $fail) {

                    if (strlen($value) > 72) {
                        $fail('Password must not exceed 72 bytes.');
                    }

                },
            ],

        ]);

        $service->accept(
            $request,
            $token,
            $validated['password']
        );

        $request->session()->forget(
            'admin_invitation_token'
        );

        $request->session()->regenerate(true);

        return redirect()
            ->route('admin.login')
            ->with(
                'success',
                'Your administrator account is ready. Please sign in.'
            );
    }
}
