@extends('auth.layout')

@section('title', 'Reset Password')

@section('content')

    <div class="vtb-auth-heading">

        <span class="vtb-auth-eyebrow">
            A FRESH START
        </span>

        <h1>Make it yours again.</h1>

        <p>
            Choose a new password to regain access
            to your VTB account.
        </p>

    </div>

    <form
        action="{{ route('password.update') }}"
        method="POST"
        class="vtb-auth-form"
        data-auth-form
        data-loading-message="Updating your password..."
    >

        @csrf

        <input type="hidden"
               name="token"
               value="{{ $token }}">

        <div class="vtb-auth-field">

            <label for="email">Email address</label>

            <input
                type="email"
                id="email"
                name="email"
                value="{{ old('email', is_string($email) ? $email : '') }}"
                autocomplete="email"
                maxlength="255"
                required
            >

        </div>

        <div class="vtb-auth-field">

            <label for="password">New password</label>

            <div class="vtb-auth-password">

                <input
                    type="password"
                    id="password"
                    name="password"
                    placeholder="Enter new password"
                    autocomplete="new-password"
                    minlength="12"
                    maxlength="72"
                    data-password-strength
                    required
                >

                <button
                    type="button"
                    class="vtb-auth-password-toggle"
                    data-password-toggle="password"
                    aria-label="Show password"
                    aria-pressed="false"
                >
                    Show
                </button>

            </div>

            <div class="vtb-auth-strength"
                 id="vtb-password-strength"
                 hidden>

                <div class="vtb-auth-strength-bars">
                    <span></span>
                    <span></span>
                    <span></span>
                    <span></span>
                </div>

                <p id="vtb-password-strength-label"
                   aria-live="polite">
                    Password strength
                </p>

            </div>

            <small class="vtb-auth-field-hint">
                At least 8 characters, including letters
                and numbers.
            </small>

        </div>

        <div class="vtb-auth-field">

            <label for="password_confirmation">
                Confirm new password
            </label>

            <div class="vtb-auth-password">

                <input
                    type="password"
                    id="password_confirmation"
                    name="password_confirmation"
                    placeholder="Confirm new password"
                    autocomplete="new-password"
                    minlength="8"
                    maxlength="72"
                    required
                >

                <button
                    type="button"
                    class="vtb-auth-password-toggle"
                    data-password-toggle="password_confirmation"
                    aria-label="Show password"
                    aria-pressed="false"
                >
                    Show
                </button>

            </div>

            <small id="vtb-password-match"
                   aria-live="polite"></small>

        </div>

        <button type="submit" class="vtb-auth-submit">

            <span>Reset password</span>

            <svg width="20" height="20"
                 viewBox="0 0 24 24"
                 fill="none"
                 aria-hidden="true">

                <path
                    d="M5 12h14m-7-7 7 7-7 7"
                    stroke="currentColor"
                    stroke-width="1.5"
                    stroke-linecap="round"
                    stroke-linejoin="round"
                />

            </svg>

        </button>

    </form>

    <div class="vtb-auth-switch">

        <p>
            <a href="{{ route('login') }}">
                Back to sign in
            </a>
        </p>

    </div>

@endsection