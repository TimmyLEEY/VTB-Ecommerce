@extends('auth.layout')

@section('title', 'Create Account')

@section('content')

    <div class="vtb-auth-heading">

        <span class="vtb-auth-eyebrow">
            BECOME A BELIEVER
        </span>

        <h1>Belong to something greater.</h1>

        <p>
            Create your VTB account and discover a world
            built around confidence, identity and belief.
        </p>

    </div>

    <a href="{{ route('google.redirect') }}"
       class="vtb-auth-google"
       data-auth-navigation
       data-loading-message="Connecting to Google...">

        <svg width="21" height="21"
             viewBox="0 0 48 48"
             aria-hidden="true">

            <path fill="#4285F4"
                d="M43.6 24.5c0-1.4-.1-2.8-.4-4.1H24v7.8h11a9.4 9.4 0 0 1-4.1 6.2v5.1h6.7c3.9-3.6 6-8.8 6-15z"/>

            <path fill="#34A853"
                d="M24 44c5.5 0 10.1-1.8 13.9-5.2l-6.7-5.1c-1.8 1.2-4.2 2-7.2 2-5.3 0-9.8-3.6-11.4-8.4H5.7v5.3A20 20 0 0 0 24 44z"/>

            <path fill="#FBBC05"
                d="M12.6 27.3a12 12 0 0 1 0-6.6v-5.3H5.7a20 20 0 0 0 0 17.2z"/>

            <path fill="#EA4335"
                d="M24 12c3 0 5.7 1 7.8 3l5.8-5.7A19.2 19.2 0 0 0 24 4 20 20 0 0 0 5.7 15.4l6.9 5.3C14.2 15.8 18.7 12 24 12z"/>

        </svg>

        <span>Continue with Google</span>

    </a>

    <div class="vtb-auth-divider">
        <span></span>
        <p>OR REGISTER WITH EMAIL</p>
        <span></span>
    </div>

    <form
        action="{{ route('register.store') }}"
        method="POST"
        class="vtb-auth-form"
        data-auth-form
        data-loading-message="Creating your account..."
    >

        @csrf

        <div class="vtb-auth-field">

            <label for="name">Full name</label>

            <input
                type="text"
                id="name"
                name="name"
                value="{{ old('name') }}"
                placeholder="Enter your full name"
                autocomplete="name"
                minlength="2"
                maxlength="100"
                required
            >

        </div>

        <div class="vtb-auth-field">

            <label for="email">Email address</label>

            <input
                type="email"
                id="email"
                name="email"
                value="{{ old('email') }}"
                placeholder="Enter your email address"
                autocomplete="email"
                maxlength="255"
                required
            >

        </div>

        <div class="vtb-auth-field">

            <label for="phone">
                Phone number
                <small>(Optional)</small>
            </label>

            <input
                type="tel"
                id="phone"
                name="phone"
                value="{{ old('phone') }}"
                placeholder="+234"
                autocomplete="tel"
                maxlength="30"
            >

        </div>

        <div class="vtb-auth-field">

            <label for="password">Password</label>

            <div class="vtb-auth-password">

                <input
                    type="password"
                    id="password"
                    name="password"
                    placeholder="Create a password"
                    autocomplete="new-password"
                    minlength="8"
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
                Confirm password
            </label>

            <div class="vtb-auth-password">

                <input
                    type="password"
                    id="password_confirmation"
                    name="password_confirmation"
                    placeholder="Confirm your password"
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

        <label class="vtb-auth-checkbox vtb-auth-terms">

            <input
                type="checkbox"
                name="terms"
                value="1"
                @checked(old('terms'))
                required
            >

            <span>
                I agree to the VTB Terms and Conditions.
            </span>

        </label>

        <button type="submit" class="vtb-auth-submit">

            <span>Create my account</span>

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
            Already a member?

            <a href="{{ route('login') }}">
                Sign in
            </a>
        </p>

    </div>

    <div class="vtb-auth-signature">
        <span>V.</span>
        <p>YOUR JOURNEY BEGINS WITH BELIEF.</p>
    </div>

@endsection