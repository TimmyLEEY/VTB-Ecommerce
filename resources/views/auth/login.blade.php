@extends('auth.layout')

@section('title', 'Sign In')

@section('content')

    <div class="vtb-auth-heading">

        <span class="vtb-auth-eyebrow">
            THE VTB COMMUNITY
        </span>

        <h1>Welcome back.</h1>

        <p>
            Sign in to your account and continue your VTB journey.
        </p>

    </div>


    {{-- Google Authentication --}}

    <a
        href="{{ route('google.redirect') }}"
        class="vtb-auth-google"
        data-auth-navigation
        data-loading-message="Connecting to Google..."
    >

        <svg width="21"
             height="21"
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

        <p>OR SIGN IN WITH EMAIL</p>

        <span></span>

    </div>


    {{-- Login Form --}}

    <form
        action="{{ route('login.store') }}"
        method="POST"
        class="vtb-auth-form"
        data-auth-form
        data-loading-message="Signing you in..."
    >

        @csrf

        {{-- Email --}}

        <div class="vtb-auth-field">

            <label for="email">
                Email address
            </label>

            <input
                type="email"
                name="email"
                id="email"
                value="{{ old('email') }}"
                placeholder="Enter your email address"
                autocomplete="email"
                maxlength="255"
                required
                @error('email') aria-invalid="true" @enderror
            >

        </div>


        {{-- Password --}}

        <div class="vtb-auth-field">

            <label for="password">
                Password
            </label>

            <div class="vtb-auth-password">

                <input
                    type="password"
                    name="password"
                    id="password"
                    placeholder="Enter your password"
                    autocomplete="current-password"
                    maxlength="72"
                    required
                    @error('password') aria-invalid="true" @enderror
                >

                <button
                    type="button"
                    class="vtb-auth-password-toggle"
                    data-password-toggle="password"
                    aria-label="Show password"
                    aria-pressed="false"
                >

                    <svg width="20"
                         height="20"
                         viewBox="0 0 24 24"
                         fill="none"
                         aria-hidden="true">

                        <path
                            d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7-10-7-10-7z"
                            stroke="currentColor"
                            stroke-width="1.5"
                        />

                        <circle
                            cx="12"
                            cy="12"
                            r="3"
                            stroke="currentColor"
                            stroke-width="1.5"
                        />

                    </svg>

                </button>

            </div>

        </div>


        {{-- Remember Me --}}

        <div class="vtb-auth-options">

            <label class="vtb-auth-checkbox">

                <input
                    type="checkbox"
                    name="remember"
                    value="1"
                    @checked(old('remember'))
                >

                <span>Remember me</span>

            </label>

            <a
                href="{{ route('password.request') }}"
                class="vtb-auth-text-link"
            >
                Forgot password?
            </a>

        </div>


        {{-- Submit Button --}}

        <button
            type="submit"
            class="vtb-auth-submit"
        >

            <span>Sign in</span>

            <svg width="20"
                 height="20"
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
            New to VTB?

            <a href="{{ route('register') }}">
                Create an account
            </a>
        </p>

    </div>


    <div class="vtb-auth-signature">

        <span>V.</span>

        <p>
            BELIEVE IN WHO YOU ARE.
        </p>

    </div>

@endsection