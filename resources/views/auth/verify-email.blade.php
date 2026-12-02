@extends('auth.layout')

@section('title', 'Verify Email')

@section('content')

    <div class="vtb-auth-feature-icon vtb-auth-mail-icon">

        <svg width="34" height="34"
             viewBox="0 0 24 24"
             fill="none"
             aria-hidden="true">

            <rect
                x="3" y="5"
                width="18" height="14"
                rx="2"
                stroke="currentColor"
                stroke-width="1.3"
            />

            <path
                d="m3 7 9 6 9-6"
                stroke="currentColor"
                stroke-width="1.3"
                stroke-linecap="round"
                stroke-linejoin="round"
            />

        </svg>

    </div>

    <div class="vtb-auth-heading">

        <span class="vtb-auth-eyebrow">
            ONE LAST STEP
        </span>

        <h1>You're almost there.</h1>

        <p>
            Verify your email address to unlock
            your VTB account.
        </p>

    </div>

    <div class="vtb-auth-verification-card">

        <span>YOUR EMAIL ADDRESS</span>

        <strong>
            {{ auth()->user()->email }}
        </strong>

        <p>
            Check your inbox and spam folder for your
            verification link. If you haven't received it,
            request another email below.
        </p>

    </div>

    <form
        action="{{ route('verification.send') }}"
        method="POST"
        class="vtb-auth-form"
        data-auth-form
        data-loading-message="Requesting verification email..."
    >

        @csrf

        <button type="submit" class="vtb-auth-submit">

            <span>Resend verification email</span>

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

    <form
        action="{{ route('logout') }}"
        method="POST"
        class="vtb-auth-logout-form"
        data-auth-form
        data-loading-message="Signing out..."
    >

        @csrf

        <button type="submit"
                class="vtb-auth-secondary-button">

            Sign out

        </button>

    </form>

    <div class="vtb-auth-signature">
        <span>V.</span>
        <p>WELCOME TO THE COMMUNITY.</p>
    </div>

@endsection