
@extends('admin.layout')

@section('title', 'Administrators')
@section('breadcrumb', 'Administrators & Permissions')

@section('content')

<section class="va-page-heading va-team-heading">

    <div>
        <span class="va-eyebrow">WORKSPACE MANAGEMENT</span>
        <h1>Administrators.</h1>
        <p>Manage your team, invitations and access permissions.</p>
    </div>

    <a href="{{ route('admin.administrators.create') }}"
       class="va-team-button">
        <i data-lucide="plus"></i>
        Add administrator
    </a>

</section>

<div class="va-team-stats">

    <div class="va-panel">
        <span>Total team members</span>
        <h2>{{ $administrators->count() }}</h2>
    </div>

    <div class="va-panel">
        <span>Active administrators</span>
        <h2>{{ $administrators->where('is_active', true)->count() }}</h2>
    </div>

    <div class="va-panel">
        <span>Suspended accounts</span>
        <h2>{{ $administrators->where('is_active', false)->count() }}</h2>
    </div>

</div>

<section class="va-panel va-team-panel">

    <div class="va-panel-heading">
        <div>
            <h2>Your team</h2>
            <p>Administrator accounts and their access levels.</p>
        </div>
        <i data-lucide="users"></i>
    </div>

    <div class="va-team-table-wrap">

        <table class="va-team-table">

            <thead>
                <tr>
                    <th>Administrator</th>
                    <th>Role</th>
                    <th>Status</th>
                    <th>Last sign in</th>
                    <th>Actions</th>
                </tr>
            </thead>

            <tbody>

                @foreach($administrators as $administrator)

                    <tr>

                        <td>
                            <div class="va-team-person">

                                <div class="va-avatar">
                                    {{ strtoupper(mb_substr($administrator->name, 0, 1)) }}
                                </div>

                                <div>
                                    <strong>{{ $administrator->name }}</strong>
                                    <small>{{ $administrator->email }}</small>
                                </div>

                            </div>
                        </td>

                        <td>
                            {{ ucfirst($administrator->admin_role ?? 'Unassigned') }}
                        </td>

                        <td>
                            <span class="va-team-status {{ $administrator->isActive() ? 'active' : 'inactive' }}">
                                {{ $administrator->isActive() ? 'Active' : 'Suspended' }}
                            </span>
                        </td>

                        <td>
                            {{ $administrator->last_login_at?->format('d M Y, H:i') ?? 'Never' }}
                        </td>

                        <td>

                            @if($administrator->isOwner())

                                <span class="va-muted">
                                    Protected owner
                                </span>

                            @else

                                <div class="va-team-actions">

                                    <a href="{{ route('admin.administrators.edit', $administrator->id) }}"
                                       class="va-team-small-button">
                                        Edit
                                    </a>

                                    <button type="button"
                                        class="va-team-small-button"
                                        data-team-action
                                        data-title="{{ $administrator->isActive() ? 'Suspend administrator' : 'Reactivate administrator' }}"
                                        data-url="{{ route('admin.administrators.status', $administrator->id) }}"
                                        data-method="PATCH"
                                        data-active="{{ $administrator->isActive() ? '0' : '1' }}">
                                        {{ $administrator->isActive() ? 'Suspend' : 'Reactivate' }}
                                    </button>

                                    <button type="button"
                                        class="va-team-small-button"
                                        data-team-action
                                        data-title="Revoke all administrator sessions"
                                        data-url="{{ route('admin.administrators.revoke', $administrator->id) }}"
                                        data-method="POST">
                                        Sign out
                                    </button>

                                </div>

                            @endif

                        </td>

                    </tr>

                @endforeach

            </tbody>

        </table>

    </div>

</section>

<section class="va-panel va-team-panel">

    <div class="va-panel-heading">
        <div>
            <h2>Invitations</h2>
            <p>Manage pending and previous team invitations.</p>
        </div>
        <i data-lucide="mail"></i>
    </div>

    <div class="va-team-table-wrap">

        <table class="va-team-table">

            <thead>
                <tr>
                    <th>Invitee</th>
                    <th>Role</th>
                    <th>Status</th>
                    <th>Expires</th>
                    <th>Actions</th>
                </tr>
            </thead>

            <tbody>

                @forelse($invitations as $invitation)

                    <tr>

                        <td>
                            <strong>{{ $invitation->name }}</strong>
                            <small>{{ $invitation->email }}</small>
                        </td>

                        <td>{{ ucfirst($invitation->admin_role) }}</td>

                        <td>{{ $invitation->status }}</td>

                        <td>
                            {{ $invitation->expires_at->format('d M Y, H:i') }}
                        </td>

                        <td>

                            @if(!$invitation->accepted_at && !$invitation->cancelled_at)

                                <div class="va-team-actions">

                                    <button type="button"
                                        class="va-team-small-button"
                                        data-team-action
                                        data-title="Resend invitation"
                                        data-url="{{ route('admin.administrators.resend', $invitation->id) }}"
                                        data-method="POST">
                                        Resend
                                    </button>

                                    <button type="button"
                                        class="va-team-small-button"
                                        data-team-action
                                        data-title="Cancel invitation"
                                        data-url="{{ route('admin.administrators.cancel', $invitation->id) }}"
                                        data-method="DELETE">
                                        Cancel
                                    </button>

                                </div>

                            @else

                                <span class="va-muted">Closed</span>

                            @endif

                        </td>

                    </tr>

                @empty

                    <tr>
                        <td colspan="5">No invitations yet.</td>
                    </tr>

                @endforelse

            </tbody>

        </table>

    </div>

    <div class="va-team-pagination">
        {{ $invitations->links() }}
    </div>

</section>

<dialog id="va-team-dialog" class="va-team-dialog">

    <form method="POST" id="va-team-action-form">

        @csrf

        <input type="hidden" name="_method" id="va-team-method">
        <input type="hidden" name="is_active" id="va-team-active" disabled>

        <h2 id="va-team-dialog-title">Confirm action</h2>

        <p>Enter your current password to authorize this operation.</p>

        <div class="va-form-field">
            <label for="team_current_password">Current password</label>
            <input type="password"
                   name="current_password"
                   id="team_current_password"
                   autocomplete="current-password"
                   maxlength="72"
                   required>
        </div>

        <div class="va-team-actions">

            <button type="button"
                    id="va-team-dialog-close"
                    class="va-team-small-button">
                Cancel
            </button>

            <button type="submit" class="va-team-button">
                Confirm action
            </button>

        </div>

    </form>

</dialog>

@endsection

@push('scripts')

<script>

    const teamDialog = document.getElementById('va-team-dialog');
    const teamForm = document.getElementById('va-team-action-form');
    const teamActive = document.getElementById('va-team-active');

    document.querySelectorAll('[data-team-action]').forEach(button => {

        button.addEventListener('click', () => {

            teamForm.reset();

            teamForm.action = button.dataset.url;

            document.getElementById('va-team-method').value =
                button.dataset.method;

            document.getElementById('va-team-dialog-title').textContent =
                button.dataset.title;

            teamActive.disabled = button.dataset.active === undefined;

            teamActive.value = button.dataset.active ?? '';

            teamDialog.showModal();

        });

    });

    document.getElementById('va-team-dialog-close')
        .addEventListener('click', () => teamDialog.close());

    teamDialog.addEventListener('close', () => teamForm.reset());

</script>

@endpush
