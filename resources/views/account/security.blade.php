@extends('account.layout')

@section('title', 'Account Security')

@section('content')

@php

    $eventLabels = [
        'password_changed' => 'Password updated',
        'password_created' => 'Account password created',
        'password_reset' => 'Password recovered',
        'session_revoked' => 'Device signed out',
        'other_sessions_revoked' => 'Other devices signed out',
        'phone_verified' => 'Phone number verified',
        'two_factor_enabled' => 'Two-factor authentication enabled',
        'two_factor_disabled' => 'Two-factor authentication disabled',
    ];

@endphp

<div class="vtb-security" id="vtb-security">

    {{-- Security Hero --}}

    <section class="vtb-sec-hero">

        <div class="vtb-sec-hero-decoration"
             aria-hidden="true"></div>

        <div class="vtb-sec-hero-content">

            <span class="vtb-sec-eyebrow">
                YOUR PRIVACY. YOUR CONTROL.
            </span>

            <h2>
                Account <em>security.</em>
            </h2>

            <p>
                Your identity deserves protection.
                Manage your credentials, connected devices
                and access to your VTB account.
            </p>

            <div class="vtb-sec-hero-label">

                <svg viewBox="0 0 24 24"
                     fill="none"
                     stroke="currentColor"
                     stroke-width="1.5">

                    <path d="M12 22s8-4 8-11V5l-8-3-8 3v6c0 7 8 11 8 11z"/>

                    <path d="m9 12 2 2 4-4"/>

                </svg>

                ACCOUNT PROTECTION

            </div>

        </div>

        <span class="vtb-sec-hero-mark"
              aria-hidden="true">

            V.

        </span>

    </section>


    {{-- Verification Overview --}}

    <div class="vtb-sec-overview">

        <article class="vtb-sec-overview-card">

            <div class="vtb-sec-icon">

                <svg viewBox="0 0 24 24"
                     fill="none"
                     stroke="currentColor"
                     stroke-width="1.5">

                    <rect x="3" y="5" width="18"
                          height="14" rx="2"/>

                    <path d="m3 7 9 6 9-6"/>

                </svg>

            </div>

            <span class="vtb-sec-small-label">
                EMAIL ADDRESS
            </span>

            <h3>
                {{ $user->hasVerifiedEmail()
                    ? 'Email verified'
                    : 'Not verified' }}
            </h3>

            <p>{{ $user->email }}</p>

            <span class="vtb-sec-status
                {{ $user->hasVerifiedEmail()
                    ? 'is-verified'
                    : 'is-pending' }}">

                <span></span>

                {{ $user->hasVerifiedEmail()
                    ? 'Verified'
                    : 'Verification required' }}

            </span>

        </article>


        <article class="vtb-sec-overview-card">

            <div class="vtb-sec-icon">

                <svg viewBox="0 0 24 24"
                     fill="none"
                     stroke="currentColor"
                     stroke-width="1.5">

                    <rect x="6" y="2" width="12"
                          height="20" rx="3"/>

                    <path d="M10 18h4"/>

                </svg>

            </div>

            <span class="vtb-sec-small-label">
                PHONE NUMBER
            </span>

            <h3>Not verified</h3>

            <p>
                {{ $user->phone ?: 'No phone number added' }}
            </p>

            <span class="vtb-sec-status is-pending">

                <span></span>

                Verification coming soon

            </span>

        </article>

    </div>


    {{-- Authentication Methods --}}

    <section class="vtb-sec-panel">

        <header class="vtb-sec-panel-heading">

            <span class="vtb-sec-small-label">
                01 / AUTHENTICATION
            </span>

            <h3>Sign-in methods.</h3>

            <p>
                Manage the ways you access your account.
            </p>

        </header>


        {{-- Password --}}

        <div class="vtb-sec-setting">

            <div class="vtb-sec-icon">

                <svg viewBox="0 0 24 24"
                     fill="none"
                     stroke="currentColor"
                     stroke-width="1.5">

                    <rect x="4" y="10" width="16"
                          height="11" rx="2"/>

                    <path d="M8 10V6a4 4 0 0 1 8 0v4"/>

                    <path d="M12 14v3"/>

                </svg>

            </div>

            <div class="vtb-sec-setting-info">

                <h4>Account password</h4>

                @if($user->hasPassword())

                    <p>

                        @if($user->password_changed_at)

                            Last updated
                            {{ $user->password_changed_at->diffForHumans() }}

                        @else

                            Sign in securely using your password.

                        @endif

                    </p>

                @else

                    <p>
                        Create a password for an additional
                        way to sign in.
                    </p>

                @endif

            </div>

            @if($user->hasPassword())

                <button type="button"
                        class="vtb-sec-outline-button"
                        data-sec-open="vtb-password-dialog">

                    Change password

                </button>

            @elseif($user->hasGoogleAccount())

                <form method="POST"
                      action="{{ route('account.security.password.request') }}"
                      data-account-form
                      data-loading-message="Sending verification email...">

                    @csrf

                    <button type="submit"
                            class="vtb-sec-outline-button">

                        Create password

                    </button>

                </form>

            @else

                <span class="vtb-sec-muted">
                    Unavailable
                </span>

            @endif

        </div>


        {{-- Google --}}

        <div class="vtb-sec-setting">

            <div class="vtb-sec-icon vtb-sec-google">

                <svg viewBox="0 0 48 48"
                     aria-hidden="true">

                    <path fill="#4285F4"
                          d="M43.6 24.5c0-1.4-.1-2.8-.4-4.1H24v7.8h11a9.4 9.4 0 0 1-4.1 6.2v5h6.7c3.9-3.6 6-8.8 6-14.9z"/>

                    <path fill="#34A853"
                          d="M24 44c5.5 0 10.1-1.8 13.5-4.9l-6.7-5c-1.8 1.2-4.1 1.9-6.8 1.9-5.3 0-9.8-3.6-11.4-8.4H5.7v5.2A20 20 0 0 0 24 44z"/>

                    <path fill="#FBBC05"
                          d="M12.6 27.6a12 12 0 0 1 0-7.2v-5.2H5.7a20 20 0 0 0 0 17.6z"/>

                    <path fill="#EA4335"
                          d="M24 12c3 0 5.7 1 7.8 3.1l5.9-5.9A19.3 19.3 0 0 0 24 4 20 20 0 0 0 5.7 15.2l6.9 5.2C14.2 15.6 18.7 12 24 12z"/>

                </svg>

            </div>

            <div class="vtb-sec-setting-info">

                <h4>Google account</h4>

                <p>

                    {{ $user->hasGoogleAccount()
                        ? 'Your Google sign-in is connected.'
                        : 'No Google account connected.' }}

                </p>

            </div>

            <span class="vtb-sec-status
                {{ $user->hasGoogleAccount()
                    ? 'is-verified'
                    : 'is-neutral' }}">

                <span></span>

                {{ $user->hasGoogleAccount()
                    ? 'Connected'
                    : 'Not connected' }}

            </span>

        </div>


        {{-- Two Factor --}}

        <div class="vtb-sec-setting">

            <div class="vtb-sec-icon">

                <svg viewBox="0 0 24 24"
                     fill="none"
                     stroke="currentColor"
                     stroke-width="1.5">

                    <path d="M12 22s8-4 8-11V5l-8-3-8 3v6c0 7 8 11 8 11z"/>

                    <path d="M12 8v4m0 4h.01"/>

                </svg>

            </div>

            <div class="vtb-sec-setting-info">

                <h4>Two-factor authentication</h4>

                <p>
                    An additional layer of account protection.
                </p>

            </div>

            <span class="vtb-sec-coming-soon">

                Coming soon

            </span>

        </div>

    </section>


    {{-- Active Devices --}}

    <section class="vtb-sec-panel">

        <header class="vtb-sec-panel-heading">

            <span class="vtb-sec-small-label">
                02 / DEVICE MANAGEMENT
            </span>

            <h3>Your devices.</h3>

            <p>
                Review your recent browser sessions
                and sign out of unfamiliar devices.
            </p>

        </header>

        <div class="vtb-sec-device-summary">

            <span class="vtb-sec-live-dot"></span>

            {{ count($sessions) }}

            {{ count($sessions) === 1
                ? 'active session'
                : 'active sessions' }}

        </div>


        <div class="vtb-sec-device-list">

            @foreach($sessions as $device)

                <article class="vtb-sec-device
                    {{ $device['is_current']
                        ? 'is-current'
                        : '' }}">

                    <div class="vtb-sec-icon">

                        @if(in_array(
                            $device['device'],
                            ['mobile', 'tablet'],
                            true
                        ))

                            <svg viewBox="0 0 24 24"
                                 fill="none"
                                 stroke="currentColor"
                                 stroke-width="1.5">

                                <rect x="6" y="2"
                                      width="12"
                                      height="20" rx="2"/>

                                <path d="M10 18h4"/>

                            </svg>

                        @else

                            <svg viewBox="0 0 24 24"
                                 fill="none"
                                 stroke="currentColor"
                                 stroke-width="1.5">

                                <rect x="4" y="3"
                                      width="16"
                                      height="13" rx="2"/>

                                <path d="M2 20h20l-2-4H4z"/>

                            </svg>

                        @endif

                    </div>


                    <div class="vtb-sec-device-info">

                        <h4>{{ $device['label'] }}</h4>

                        @if($device['is_current'])

                            <span class="vtb-sec-current">

                                <span></span>

                                This device

                            </span>

                        @endif

                        <p>
                            {{ $device['last_activity'] }}
                        </p>

                        <small>
                            {{ $device['ip_address'] }}
                        </small>

                    </div>


                    @unless($device['is_current'])

                        <form method="POST"
                              action="{{ route('account.security.sessions.destroy') }}"
                              data-account-form
                              data-sec-confirm="Sign out this device?"
                              data-loading-message="Signing out device...">

                            @csrf
                            @method('DELETE')

                            <input type="hidden"
                                   name="session_hash"
                                   value="{{ $device['session_hash'] }}">

                            <button type="submit"
                                    class="vtb-sec-outline-button
                                           vtb-sec-danger-button">

                                Sign out

                            </button>

                        </form>

                    @endunless

                </article>

            @endforeach

        </div>


        @if($otherSessionsCount > 0)

            <div class="vtb-sec-revoke-all">

                <div>

                    <h4>Don't recognise a device?</h4>

                    <p>
                        Sign out all other sessions while
                        keeping this browser signed in.
                    </p>

                </div>

                <button type="button"
                        class="vtb-sec-primary-button"
                        data-sec-open="vtb-revoke-dialog">

                    Sign out all other devices

                </button>

            </div>

        @else

            <div class="vtb-sec-information">

                You have no other recent browser sessions.

            </div>

        @endif

        <p class="vtb-sec-footnote">

            Device information is estimated from browser
            activity and may not identify the exact
            physical device.

        </p>

    </section>


    {{-- Security Activity --}}

    <section class="vtb-sec-panel">

        <header class="vtb-sec-panel-heading">

            <span class="vtb-sec-small-label">
                03 / ACCOUNT HISTORY
            </span>

            <h3>Security activity.</h3>

            <p>
                Recent security-related changes to your account.
            </p>

        </header>


        @forelse($securityEvents as $event)

            <article class="vtb-sec-event">

                <div class="vtb-sec-event-icon">

                    <svg viewBox="0 0 24 24"
                         fill="none"
                         stroke="currentColor"
                         stroke-width="1.5">

                        <path d="M12 22s8-4 8-11V5l-8-3-8 3v6c0 7 8 11 8 11z"/>

                        <path d="m9 12 2 2 4-4"/>

                    </svg>

                </div>

                <div class="vtb-sec-event-info">

                    <h4>

                        {{ $eventLabels[$event->event]
                            ?? 'Account security activity' }}

                    </h4>

                    <p>

                        {{ $event->created_at->format(
                            'M d, Y · H:i'
                        ) }}

                    </p>

                </div>

                <span class="vtb-sec-event-time">

                    {{ $event->created_at->diffForHumans() }}

                </span>

            </article>

        @empty

            <div class="vtb-sec-empty">

                <div class="vtb-sec-icon">

                    <svg viewBox="0 0 24 24"
                         fill="none"
                         stroke="currentColor"
                         stroke-width="1.5">

                        <circle cx="12" cy="12" r="9"/>

                        <path d="M12 7v5l3 2"/>

                    </svg>

                </div>

                <h4>No recent security activity</h4>

                <p>
                    Recorded security changes will appear here.
                </p>

            </div>

        @endforelse

    </section>


    {{-- Brand Closing --}}

    <section class="vtb-sec-closing">

        <span>V.</span>

        <h3>Confidence begins with security.</h3>

        <p>VICTORY THROUGH BELIEF.</p>

    </section>


    {{-- Change Password Dialog --}}

    @if($user->hasPassword())

        <dialog class="vtb-sec-dialog"
                id="vtb-password-dialog"
                aria-labelledby="vtb-password-title"
                data-reopen="{{ $errors->has('current_password')
                    || $errors->has('password')
                    ? 'true' : 'false' }}">

            <div class="vtb-sec-dialog-inner">

                <button type="button"
                        class="vtb-sec-dialog-close"
                        data-sec-close
                        aria-label="Close dialog">

                    &times;

                </button>

                <span class="vtb-sec-small-label">
                    PROTECT YOUR IDENTITY
                </span>

                <h3 id="vtb-password-title">

                    Change password.

                </h3>

                <p class="vtb-sec-dialog-description">

                    Choose a strong password that you
                    don't use on other websites.

                </p>

                <form method="POST"
                      action="{{ route('account.security.password.update') }}"
                      data-account-form
                      data-sec-password-form
                      data-loading-message="Updating your password...">

                    @csrf
                    @method('PATCH')

                    <div class="vtb-sec-field">

                        <label for="current_password">
                            Current password
                        </label>

                        <div class="vtb-sec-password-input">

                            <input type="password"
                                   name="current_password"
                                   id="current_password"
                                   autocomplete="current-password"
                                   maxlength="72"
                                   required>

                            <button type="button"
                                    data-sec-toggle="current_password"
                                    aria-label="Show current password"
                                    aria-pressed="false">

                                Show

                            </button>

                        </div>

                        @error('current_password')

                            <small class="vtb-sec-error">
                                {{ $message }}
                            </small>

                        @enderror

                    </div>


                    @include('account.partials.security-password-fields')


                    <div class="vtb-sec-information">

                        Other devices will be signed out
                        after your password is changed.

                    </div>


                    <div class="vtb-sec-dialog-actions">

                        <button type="button"
                                class="vtb-sec-outline-button"
                                data-sec-close>

                            Cancel

                        </button>

                        <button type="submit"
                                class="vtb-sec-primary-button">

                            Update password

                        </button>

                    </div>

                </form>

            </div>

        </dialog>

    @endif


    {{-- Revoke All Dialog --}}

    <dialog class="vtb-sec-dialog"
            id="vtb-revoke-dialog"
            aria-labelledby="vtb-revoke-title">

        <div class="vtb-sec-dialog-inner">

            <button type="button"
                    class="vtb-sec-dialog-close"
                    data-sec-close
                    aria-label="Close dialog">

                &times;

            </button>

            <span class="vtb-sec-small-label">
                DEVICE MANAGEMENT
            </span>

            <h3 id="vtb-revoke-title">

                Sign out other devices?

            </h3>

            <p class="vtb-sec-dialog-description">

                All other authenticated sessions will be
                invalidated. Your current session will
                remain signed in.

            </p>

            <form method="POST"
                  action="{{ route('account.security.sessions.destroy-others') }}"
                  data-account-form
                  data-loading-message="Securing your account...">

                @csrf
                @method('DELETE')

                <input type="hidden"
                       name="confirm"
                       value="1">

                <div class="vtb-sec-dialog-actions">

                    <button type="button"
                            class="vtb-sec-outline-button"
                            data-sec-close>

                        Cancel

                    </button>

                    <button type="submit"
                            class="vtb-sec-primary-button">

                        Confirm sign out

                    </button>

                </div>

            </form>

        </div>

    </dialog>

</div>

@endsection