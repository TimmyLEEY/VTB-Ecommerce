<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\AdminInvitation;
use App\Models\AdminActivityLog;
use App\Services\AdminManagementService;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdministratorController extends Controller
{
    public function index()
    {
        $administrators = User::query()
            ->where('role', User::ROLE_ADMIN)
            ->orderByRaw(
                "CASE WHEN admin_role = 'owner' THEN 0 ELSE 1 END"
            )
            ->orderBy('name')
            ->get();

        $invitations = AdminInvitation::query()
            ->latest('id')
            ->paginate(10);

        $permissions = config('admin.permissions', []);

        return view('admin.administrators.index', compact(
            'administrators',
            'invitations',
            'permissions'
        ));
    }

    public function create()
    {
        $permissions = config('admin.permissions', []);

        return view(
            'admin.administrators.form',
            compact('permissions')
        );
    }

    public function store(
        Request $request,
        AdminManagementService $service
    ) {

        $data = $this->validateAdministrator($request, true);

        $this->confirmPassword($request);

        $sent = $service->invite($request, $data);

        return redirect()
            ->route('admin.administrators.index')
            ->with(
                $sent ? 'success' : 'warning',
                $sent
                    ? 'Administrator invitation sent.'
                    : 'Invitation saved, but email delivery failed. Please resend.'
            );
    }

    public function edit(int $user)
    {
        $administrator = User::query()
            ->where('role', User::ROLE_ADMIN)
            ->findOrFail($user);

        abort_if($administrator->isOwner(), 403);

        $permissions = config('admin.permissions', []);

        return view('admin.administrators.form', compact(
            'administrator',
            'permissions'
        ));
    }

    public function update(
        Request $request,
        int $user,
        AdminManagementService $service
    ) {

        $data = $this->validateAdministrator($request);

        $this->confirmPassword($request);

        $service->update($request, $user, $data);

        return redirect()
            ->route('admin.administrators.index')
            ->with('success', 'Administrator updated.');
    }

    public function status(
        Request $request,
        int $user,
        AdminManagementService $service
    ) {

        $request->validate([
            'is_active' => ['required', 'boolean'],
        ]);

        $this->confirmPassword($request);

        $service->setActive(
            $request,
            $user,
            $request->boolean('is_active')
        );

        return back()->with(
            'success',
            'Administrator account status updated.'
        );
    }

    public function revoke(
        Request $request,
        int $user,
        AdminManagementService $service
    ) {

        $this->confirmPassword($request);

        $service->revokeSessions($request, $user);

        return back()->with(
            'success',
            'Administrator sessions revoked.'
        );
    }

    public function resend(
        Request $request,
        int $invitation,
        AdminManagementService $service
    ) {

        $this->confirmPassword($request);

        $sent = $service->resend($request, $invitation);

        return back()->with(
            $sent ? 'success' : 'warning',
            $sent
                ? 'New invitation sent.'
                : 'Email delivery failed. Please try again.'
        );
    }

    public function cancel(
        Request $request,
        int $invitation,
        AdminManagementService $service
    ) {

        $this->confirmPassword($request);

        $service->cancel($request, $invitation);

        return back()->with(
            'success',
            'Invitation cancelled.'
        );
    }

    public function activity()
    {
        $logs = AdminActivityLog::query()
            ->with(['actor', 'target'])
            ->latest('id')
            ->paginate(25);

        return view('admin.administrators.activity', compact(
            'logs'
        ));
    }

    private function validateAdministrator(
        Request $request,
        bool $inviting = false
    ): array {

        if ($inviting) {

            $request->merge([
                'email' => strtolower(
                    trim((string) $request->input('email'))
                ),
            ]);

        }

        $rules = [

            'name' => ['required', 'string', 'max:255'],

            'admin_role' => [
                'required',
                Rule::in([
                    User::ADMIN_MANAGER,
                    User::ADMIN_STAFF,
                ]),
            ],

            'permissions' => [
                'nullable',
                'array',
                'max:' . count(config('admin.permissions', [])),
            ],

            'permissions.*' => [
                'string',
                'distinct',
                Rule::in(
                    array_keys(config('admin.permissions', []))
                ),
            ],

        ];

        if ($inviting) {

            $rules['email'] = [
                'required',
                'string',
                'email',
                'max:255',
                'unique:users,email',
            ];

        }

        return $request->validate($rules);
    }

    private function confirmPassword(Request $request): void
    {
        $request->validate([
            'current_password' => [
                'required',
                'string',
                'max:72',
            ],
        ]);

        $password = $request->input('current_password');

        if (
            strlen($password) > 72
            || !Hash::check(
                $password,
                $request->user()->password
            )
        ) {

            throw ValidationException::withMessages([
                'current_password' =>
                    'Your current password is incorrect.',
            ]);

        }
    }
}
