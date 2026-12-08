
@extends('admin.layout')

@section('title', 'Account Security')

@section('breadcrumb', 'Account Security')

@section('content')

<section class="va-page-heading">

    <div>

        <span class="va-eyebrow">
            PRIVATE WORKSPACE
        </span>

        <h1>Account security.</h1>

        <p>
            Manage your credentials and protect your administrator account.
        </p>

    </div>

</section>

<div class="va-security-grid">

    <section class="va-panel">

        <div class="va-panel-heading">

            <div>

                <h2>Change password</h2>

                <p>
                    Choose a strong password to secure your account.
                </p>

            </div>

            <i data-lucide="lock-keyhole"></i>

        </div>

        <form
            method="POST"
            action="{{ route('admin.security.password.update') }}"
            class="va-security-form"
        >

            @csrf

            @method('PUT')

            @foreach([
                [
                    'current_password',
                    'Current password',
                    'current-password'
                ],
                [
                    'password',
                    'New password',
                    'new-password'
                ],
                [
                    'password_confirmation',
                    'Confirm new password',
                    'new-password'
                ],
            ] as [$field, $label, $autocomplete])

                <div class="va-form-field">

                    <label for="{{ $field }}">

                        {{ $label }}

                    </label>

                    <div class="va-password-field">

                        <input
                            type="password"
                            name="{{ $field }}"
                            id="{{ $field }}"
                            autocomplete="{{ $autocomplete }}"
                            maxlength="72"
                            @if($field !== 'current_password')
                                minlength="12"
                            @endif
                            required
                        >

                        <button
                            type="button"
                            data-password-toggle="{{ $field }}"
                            aria-label="Show password"
                            aria-pressed="false"
                        >

                            <i data-lucide="eye"></i>

                        </button>

                    </div>

                    @error($field)

                        <small class="va-field-error">

                            {{ $message }}

                        </small>

                    @enderror

                </div>

            @endforeach

            <div class="va-password-rules">

                <strong>Password requirements</strong>

                <p>Use at least 12 characters.</p>

                <p>Choose a unique password.</p>

                <p>Avoid passwords used on other websites.</p>

            </div>

            <div class="va-security-notice">

                <i data-lucide="shield-check"></i>

                <p>
                    Changing your password will sign you out
                    of your other active sessions.
                </p>

            </div>

            <button type="submit" class="va-button">

                Update password

                <i data-lucide="arrow-right"></i>

            </button>

        </form>

    </section>

    <div class="va-security-aside">

        <section class="va-panel">

            <div class="va-panel-heading">

                <div>

                    <h2>Your account</h2>

                    <p>Administrator identity and access.</p>

                </div>

                <i data-lucide="shield-check"></i>

            </div>

            <div class="va-account-identity">

                <div class="va-avatar va-avatar-large">

                    {{ strtoupper(mb_substr($admin->name, 0, 1)) }}

                </div>

                <h3>{{ $admin->name }}</h3>

                <p>{{ $admin->email }}</p>

                <span class="va-status green">

                    Active account

                </span>

            </div>

            <div class="va-account-details">

                <div>

                    <span>Access level</span>

                    <strong>
                        {{ ucfirst($admin->admin_role ?? 'Administrator') }}
                    </strong>

                </div>

                <div>

                    <span>Email verification</span>

                    <strong>Verified</strong>

                </div>

                <div>

                    <span>Last sign in</span>

                    <strong>

                        {{ $admin->last_login_at?->format('d M Y, H:i') ?? 'Unavailable' }}

                    </strong>

                </div>

                <div>

                    <span>Password updated</span>

                    <strong>

                        {{ $admin->password_changed_at?->format('d M Y') ?? 'Unavailable' }}

                    </strong>

                </div>

            </div>

        </section>

        <section class="va-panel">

            <div class="va-panel-heading">

                <div>

                    <h2>Security activity</h2>

                    <p>Recent account security events.</p>

                </div>

                <i data-lucide="history"></i>

            </div>

            @forelse($events as $event)

                <div class="va-security-event">

                    <div class="va-overview-icon">

                        <i data-lucide="shield-check"></i>

                    </div>

                    <div>

                        <strong>

                            {{ \Illuminate\Support\Str::headline($event->event) }}

                        </strong>

                        <small>

                            {{ $event->created_at->format('d M Y, H:i') }}

                        </small>

                    </div>

                </div>

            @empty

                <p class="va-muted">

                    No security activity recorded yet.

                </p>

            @endforelse

        </section>

    </div>

</div>

@endsection

@push('scripts')

<script>

    document.querySelectorAll(
        '[data-password-toggle]'
    ).forEach(button => {

        button.addEventListener('click', () => {

            const input = document.getElementById(
                button.dataset.passwordToggle
            );

            if (!input) return;

            const visible = input.type === 'password';

            input.type = visible
                ? 'text'
                : 'password';

            button.setAttribute(
                'aria-pressed',
                String(visible)
            );

            button.setAttribute(
                'aria-label',
                visible ? 'Hide password' : 'Show password'
            );

        });

    });

</script>

@endpush
