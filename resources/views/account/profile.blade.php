@extends('account.layout')

@section('title', 'My Profile')

@section('content')

    @php
        $initial = \Illuminate\Support\Str::upper(
            \Illuminate\Support\Str::substr(
                trim($user->name), 0, 1
            )
        );
    @endphp


    <!-- ==========================================
         PROFILE HEADER
    =========================================== -->

    <section class="vtb-profile-header">

        <div>

            <a href="{{ route('account.index') }}"
               class="vtb-profile-back">

                <span aria-hidden="true">←</span>

                Back to overview

            </a>

            <span class="vtb-account-eyebrow">

                YOUR PERSONAL IDENTITY

            </span>

            <h2>My profile.</h2>

            <p>

                Manage your personal information
                and VTB membership.

            </p>

        </div>

        <span class="vtb-profile-header-mark"
              aria-hidden="true">

            VTB

        </span>

    </section>


    <!-- ==========================================
         CUSTOMER IDENTITY CARD
    =========================================== -->

    <section class="vtb-profile-identity">

        <div class="vtb-profile-avatar">

            {{ $initial }}

        </div>

        <div class="vtb-profile-identity-details">

            <span class="vtb-account-eyebrow">

                THE VTB COMMUNITY

            </span>

            <h3>{{ $user->name }}</h3>

            <p>{{ $user->email }}</p>

            @if($user->hasVerifiedEmail())

                <span class="vtb-profile-verified">

                    <svg width="16"
                         height="16"
                         viewBox="0 0 24 24"
                         fill="none"
                         stroke="currentColor"
                         stroke-width="1.5"
                         aria-hidden="true">

                        <circle cx="12"
                                cy="12"
                                r="9"/>

                        <path d="m8 12 3 3 5-6"/>

                    </svg>

                    Email verified

                </span>

            @endif

        </div>

        <div class="vtb-profile-member-since">

            <span>MEMBER SINCE</span>

            <strong>

                {{ $user->created_at->format('F Y') }}

            </strong>

        </div>

    </section>


    <!-- ==========================================
         PERSONAL INFORMATION
    =========================================== -->

    <section class="vtb-profile-panel">

        <div class="vtb-profile-panel-heading">

            <div>

                <span class="vtb-account-eyebrow">

                    01 — YOUR DETAILS

                </span>

                <h3>Personal information.</h3>

                <p>

                    Keep your account information
                    accurate and up to date.

                </p>

            </div>

            <div class="vtb-profile-panel-icon">

                <svg width="25"
                     height="25"
                     viewBox="0 0 24 24"
                     fill="none"
                     stroke="currentColor"
                     stroke-width="1.4"
                     stroke-linecap="round"
                     aria-hidden="true">

                    <circle cx="12" cy="7" r="4"/>

                    <path d="M4 21v-2a8 8 0 0 1 16 0v2"/>

                </svg>

            </div>

        </div>


        <!-- PROFILE FORM -->

        <form action="{{ route('account.profile.update') }}"
              method="POST"
              class="vtb-profile-form"
              data-account-form
              data-loading-message="Updating your profile...">

            @csrf

            @method('PATCH')


            <!-- FULL NAME -->

            <div class="vtb-profile-field">

                <label for="profile-name">

                    Full name

                    <span>*</span>

                </label>

                <input type="text"
                       id="profile-name"
                       name="name"
                       value="{{ old('name', $user->name) }}"
                       placeholder="Enter your full name"
                       autocomplete="name"
                       minlength="2"
                       maxlength="100"
                       required
                       @error('name')
                           aria-invalid="true"
                           aria-describedby="profile-name-error"
                       @enderror>

                @error('name')

                    <p class="vtb-profile-field-error"
                       id="profile-name-error">

                        {{ $message }}

                    </p>

                @enderror

            </div>


            <!-- EMAIL ADDRESS -->

            <div class="vtb-profile-field">

                <label for="profile-email">

                    Email address

                </label>

                <div class="vtb-profile-locked-field">

                    <input type="email"
                           id="profile-email"
                           value="{{ $user->email }}"
                           autocomplete="email"
                           aria-describedby="profile-email-hint"
                           readonly>

                    <svg width="19"
                         height="19"
                         viewBox="0 0 24 24"
                         fill="none"
                         stroke="currentColor"
                         stroke-width="1.5"
                         stroke-linecap="round"
                         aria-hidden="true">

                        <rect x="4"
                              y="10"
                              width="16"
                              height="11"
                              rx="2"/>

                        <path d="M8 10V7a4 4 0 0 1 8 0v3"/>

                    </svg>

                </div>

                <p class="vtb-profile-field-hint"
                   id="profile-email-hint">

                    For security, your email address
                    cannot currently be changed here.

                </p>

            </div>


            <!-- PHONE NUMBER -->

            <div class="vtb-profile-field">

                <label for="profile-phone">

                    Phone number

                    <small>Optional</small>

                </label>

                <input type="tel"
                       id="profile-phone"
                       name="phone"
                       value="{{ old('phone', $user->phone) }}"
                       placeholder="+2348012345678"
                       autocomplete="tel"
                       inputmode="tel"
                       maxlength="16"
                       aria-describedby="profile-phone-hint @error('phone') profile-phone-error @enderror"
                       @error('phone')
                           aria-invalid="true"
                       @enderror>

                <p class="vtb-profile-field-hint"
                   id="profile-phone-hint">

                    Include your international country code,
                    without spaces.

                </p>

                @error('phone')

                    <p class="vtb-profile-field-error"
                       id="profile-phone-error">

                        {{ $message }}

                    </p>

                @enderror

                <div class="vtb-profile-phone-notice">

                    <svg width="18"
                         height="18"
                         viewBox="0 0 24 24"
                         fill="none"
                         stroke="currentColor"
                         stroke-width="1.5"
                         stroke-linecap="round"
                         aria-hidden="true">

                        <circle cx="12"
                                cy="12"
                                r="9"/>

                        <path d="M12 11v5M12 8h.01"/>

                    </svg>

                    <span>

                        SMS verification is not yet available.
                        Your phone number will remain unverified.

                    </span>

                </div>

            </div>


            <!-- FORM ACTIONS -->

            <div class="vtb-profile-form-actions">

                <a href="{{ route('account.index') }}"
                   class="vtb-profile-cancel">

                    Cancel

                </a>

                <button type="submit"
                        class="vtb-profile-submit">

                    <span>Save changes</span>

                    <svg width="20"
                         height="20"
                         viewBox="0 0 24 24"
                         fill="none"
                         stroke="currentColor"
                         stroke-width="1.5"
                         stroke-linecap="round"
                         stroke-linejoin="round"
                         aria-hidden="true">

                        <path d="M4 12h15m-6-6 6 6-6 6"/>

                    </svg>

                </button>

            </div>

        </form>

    </section>


    <!-- ==========================================
         ACCOUNT INFORMATION
    =========================================== -->

    <section class="vtb-profile-panel">

        <div class="vtb-profile-panel-heading">

            <div>

                <span class="vtb-account-eyebrow">

                    02 — YOUR MEMBERSHIP

                </span>

                <h3>Account information.</h3>

                <p>

                    Details about your VTB account
                    and authentication method.

                </p>

            </div>

            <div class="vtb-profile-panel-icon">

                <svg width="25"
                     height="25"
                     viewBox="0 0 24 24"
                     fill="none"
                     stroke="currentColor"
                     stroke-width="1.4"
                     stroke-linejoin="round"
                     aria-hidden="true">

                    <path d="M12 22s8-4 8-11V5l-8-3-8 3v6c0 7 8 11 8 11z"/>

                    <path d="m9 12 2 2 4-4"/>

                </svg>

            </div>

        </div>


        <div class="vtb-profile-account-details">

            <div class="vtb-profile-detail-row">

                <span>Membership</span>

                <strong>VTB Community Member</strong>

            </div>

            <div class="vtb-profile-detail-row">

                <span>Account status</span>

                <strong class="vtb-profile-active">

                    <span aria-hidden="true"></span>

                    Active

                </strong>

            </div>

            <div class="vtb-profile-detail-row">

                <span>Email verification</span>

                <strong>

                    {{ $user->hasVerifiedEmail()
                        ? 'Verified'
                        : 'Not verified' }}

                </strong>

            </div>

            <div class="vtb-profile-detail-row">

                <span>Phone verification</span>

                <strong>Not verified</strong>

            </div>

            <div class="vtb-profile-detail-row">

                <span>Sign-in method</span>

                <strong>

                    @if($user->hasGoogleAccount() && $user->hasPassword())

                        Google and Password

                    @elseif($user->hasGoogleAccount())

                        Google Account

                    @else

                        Email and Password

                    @endif

                </strong>

            </div>

            <div class="vtb-profile-detail-row">

                <span>Account created</span>

                <strong>

                    {{ $user->created_at->format('d F Y') }}

                </strong>

            </div>

            <div class="vtb-profile-detail-row">

                <span>Last sign-in</span>

                <strong>

                    {{ $user->last_login_at
                        ? $user->last_login_at->format('d M Y, h:i A')
                        : 'Not available' }}

                </strong>

            </div>

        </div>

        @if(\Illuminate\Support\Facades\Route::has('account.security'))

            <a href="{{ route('account.security') }}"
               class="vtb-profile-security-link">

                Manage account security

                <span aria-hidden="true">↗</span>

            </a>

        @endif

    </section>


    <!-- ==========================================
         PRIVACY MESSAGE
    =========================================== -->

    <section class="vtb-profile-privacy">

        <svg width="25"
             height="25"
             viewBox="0 0 24 24"
             fill="none"
             stroke="currentColor"
             stroke-width="1.4"
             stroke-linecap="round"
             aria-hidden="true">

            <rect x="4"
                  y="10"
                  width="16"
                  height="11"
                  rx="2"/>

            <path d="M8 10V7a4 4 0 0 1 8 0v3"/>

        </svg>

        <div>

            <strong>Your information. Your identity.</strong>

            <p>

                Your personal account information is
                accessible through your authenticated
                VTB member space.

            </p>

        </div>

    </section>


    <!-- BRAND CLOSING -->

    <section class="vtb-account-closing">

        <span>VTB</span>

        <h2>Believe in who you are.</h2>

        <p>VICTORY THROUGH BELIEF</p>

    </section>

@endsection