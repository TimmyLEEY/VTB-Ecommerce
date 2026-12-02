@extends('account.layout')

@section('title', 'Create Password')

@section('content')

<div class="vtb-security" id="vtb-security">

    <a href="{{ route('account.security') }}"
       class="vtb-sec-back">

        &larr; Back to account security

    </a>

    <section class="vtb-sec-hero">

        <div class="vtb-sec-hero-decoration"
             aria-hidden="true"></div>

        <div class="vtb-sec-hero-content">

            <span class="vtb-sec-eyebrow">

                YOUR IDENTITY. YOUR CONTROL.

            </span>

            <h2>

                Make it <em>yours.</em>

            </h2>

            <p>

                Create your personal VTB password.
                Your Google sign-in will remain available.

            </p>

        </div>

        <span class="vtb-sec-hero-mark"
              aria-hidden="true">

            V.

        </span>

    </section>


    <section class="vtb-sec-panel
                    vtb-sec-create-panel">

        <header class="vtb-sec-panel-heading">

            <span class="vtb-sec-small-label">

                A SECURE NEW BEGINNING

            </span>

            <h3>Create your password.</h3>

            <p>

                Your email verification link has been
                validated. Choose your new password below.

            </p>

        </header>


        <div class="vtb-sec-verified-email">

            <div class="vtb-sec-icon">

                <svg viewBox="0 0 24 24"
                     fill="none"
                     stroke="currentColor"
                     stroke-width="1.5">

                    <path d="M12 22s8-4 8-11V5l-8-3-8 3v6c0 7 8 11 8 11z"/>

                    <path d="m9 12 2 2 4-4"/>

                </svg>

            </div>

            <div>

                <strong>Email verification confirmed</strong>

                <p>{{ $user->email }}</p>

            </div>

        </div>


        <form method="POST"
              action="{{ route('account.security.password.store') }}"
              data-account-form
              data-sec-password-form
              data-loading-message="Creating your password...">

            @csrf

            <input type="hidden"
                   name="token"
                   value="{{ $token }}">


            @include('account.partials.security-password-fields')


            <div class="vtb-sec-information">

                After creating your password, you can
                sign in using Google or your email
                address and password.

                Other authenticated sessions will
                be invalidated.

            </div>

            <button type="submit"
                    class="vtb-sec-primary-button
                           vtb-sec-full-button">

                Create my password

                <span>&rarr;</span>

            </button>

        </form>

    </section>


    <section class="vtb-sec-closing">

        <span>V.</span>

        <h3>Believe in who you are.</h3>

        <p>VICTORY THROUGH BELIEF.</p>

    </section>

</div>

@endsection