@extends('account.layout')

@section('title', 'Member Overview')

@section('content')

    @php
        $firstName = \Illuminate\Support\Str::before(
            trim($user->name), ' '
        );
    @endphp

    <!-- Cinematic Welcome Banner -->

    <section class="vtb-account-welcome"
             data-account-parallax>

        <img src="{{ asset('images/vtb-campaign.jpg') }}"
             class="vtb-account-welcome-image"
             alt=""
             fetchpriority="high">

        <div class="vtb-account-welcome-overlay"></div>

        <div class="vtb-account-welcome-content">

            <span class="vtb-account-welcome-eyebrow">
                YOUR PERSONAL VTB EXPERIENCE
            </span>

            <h2>

                Welcome,

                <em>{{ $firstName }}.</em>

            </h2>

            <p>
                Your world. Your identity. Your belief.
            </p>

            <a href="{{ route('shop.index') }}"
               class="vtb-account-welcome-button">

                Discover the collection

                <span aria-hidden="true">↗</span>

            </a>

        </div>

        <div class="vtb-account-welcome-edition">
            VTB — MEMBERS EDITION
        </div>

        <span class="vtb-account-welcome-mark"
              aria-hidden="true">

            VTB

        </span>

    </section>

    <!-- Membership Information -->

    <section class="vtb-account-membership">

        <div class="vtb-account-membership-icon">

            <svg width="27" height="27"
                 viewBox="0 0 24 24"
                 fill="none"
                 stroke="currentColor"
                 stroke-width="1.4"
                 stroke-linecap="round"
                 stroke-linejoin="round"
                 aria-hidden="true">

                <path d="M12 22s8-4 8-11V5l-8-3-8 3v6c0 7 8 11 8 11z"/>

                <path d="m9 12 2 2 4-4"/>

            </svg>

        </div>

        <div class="vtb-account-membership-details">

            <span>YOUR MEMBERSHIP</span>

            <strong>VTB Community Member</strong>

            <p>
                Member since
                {{ $user->created_at->format('F Y') }}
            </p>

        </div>

        @if($user->hasVerifiedEmail())

            <div class="vtb-account-verified">

                <span></span>

                Verified account

            </div>

        @endif

    </section>

    <!-- Quick Access -->

    <section class="vtb-account-section">

        <div class="vtb-account-section-heading">

            <div>

                <span class="vtb-account-eyebrow">
                    MADE FOR YOU
                </span>

                <h2>Your essentials.</h2>

            </div>

        </div>

        @php
            $quickLinks = [
                [
                    'number' => '01',
                    'title' => 'My orders',
                    'description' => 'View purchases and track deliveries.',
                    'route' => 'account.orders',
                    'icon' => 'orders',
                ],
                [
                    'number' => '02',
                    'title' => 'Saved pieces',
                    'description' => 'Keep your favourite VTB pieces close.',
                    'route' => 'account.wishlist',
                    'icon' => 'heart',
                ],
                [
                    'number' => '03',
                    'title' => 'Delivery addresses',
                    'description' => 'Manage where your orders are delivered.',
                    'route' => 'account.addresses',
                    'icon' => 'location',
                ],
                [
                    'number' => '04',
                    'title' => 'Account security',
                    'description' => 'Manage your sign-in and account protection.',
                    'route' => 'account.security',
                    'icon' => 'shield',
                ],
            ];
        @endphp

        <div class="vtb-account-quick-grid">

            @foreach($quickLinks as $item)

                @php
                    $available =
                        \Illuminate\Support\Facades\Route::has(
                            $item['route']
                        );
                @endphp

                @if($available)

                    <a href="{{ route($item['route']) }}"
                       class="vtb-account-quick-card"
                       style="--card-index: {{ $loop->index }}">

                @else

                    <article class="vtb-account-quick-card"
                             style="--card-index: {{ $loop->index }}">

                @endif

                    <div class="vtb-account-quick-top">

                        <div class="vtb-account-quick-icon">

                            <svg width="26" height="26"
                                 viewBox="0 0 24 24"
                                 fill="none"
                                 stroke="currentColor"
                                 stroke-width="1.4"
                                 stroke-linecap="round"
                                 stroke-linejoin="round"
                                 aria-hidden="true">

                                @switch($item['icon'])

                                    @case('orders')

                                        <path d="m12 3 9 5v8l-9 5-9-5V8z"/>

                                        <path d="m3 8 9 5 9-5M12 13v8"/>

                                        @break

                                    @case('heart')

                                        <path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.7l-1.1-1.1a5.5 5.5 0 0 0-7.8 7.8L12 21l8.8-8.6a5.5 5.5 0 0 0 0-7.8z"/>

                                        @break

                                    @case('location')

                                        <path d="M20 10c0 6-8 11-8 11S4 16 4 10a8 8 0 1 1 16 0z"/>

                                        <circle cx="12" cy="10" r="2.5"/>

                                        @break

                                    @case('shield')

                                        <path d="M12 22s8-4 8-11V5l-8-3-8 3v6c0 7 8 11 8 11z"/>

                                        <path d="m9 12 2 2 4-4"/>

                                        @break

                                @endswitch

                            </svg>

                        </div>

                        <span class="vtb-account-card-number">

                            {{ $item['number'] }}

                        </span>

                    </div>

                    <h3>{{ $item['title'] }}</h3>

                    <p>{{ $item['description'] }}</p>

                    <div class="vtb-account-card-bottom">

                        @if($available)

                            <span>Explore</span>

                            <span aria-hidden="true">↗</span>

                        @else

                            <span class="vtb-account-coming-soon">
                                Coming soon
                            </span>

                        @endif

                    </div>

                @if($available)
                    </a>
                @else
                    </article>
                @endif

            @endforeach

        </div>

    </section>

    <!-- Shopping Bag -->

    <section class="vtb-account-shopping">

        <div class="vtb-account-shopping-icon">

            <svg width="36" height="36"
                 viewBox="0 0 24 24"
                 fill="none"
                 stroke="currentColor"
                 stroke-width="1.2"
                 aria-hidden="true">

                <path d="M5 8h14l2 13H3L5 8z"/>

                <path d="M8 9V6a4 4 0 0 1 8 0v3"/>

            </svg>

        </div>

        <div class="vtb-account-shopping-content">

            <span class="vtb-account-eyebrow">
                YOUR NEXT STATEMENT
            </span>

            <h2>Your shopping bag.</h2>

            <p>
                Review your selected pieces and continue
                your shopping experience.
            </p>

        </div>

        <a href="{{ route('cart.index') }}"
           class="vtb-account-dark-button">

            View shopping bag

            <span aria-hidden="true">↗</span>

        </a>

    </section>

    <!-- Personal Information -->

    <section class="vtb-account-information">

        <div class="vtb-account-section-heading">

            <div>

                <span class="vtb-account-eyebrow">
                    YOUR IDENTITY
                </span>

                <h2>Account details.</h2>

            </div>

            @if(\Illuminate\Support\Facades\Route::has('account.profile'))

                <a href="{{ route('account.profile') }}"
                   class="vtb-account-inline-link">

                    Edit profile ↗

                </a>

            @endif

        </div>

        <div class="vtb-account-information-grid">

            <div class="vtb-account-information-item">

                <span>FULL NAME</span>

                <strong>{{ $user->name }}</strong>

            </div>

            <div class="vtb-account-information-item">

                <span>EMAIL ADDRESS</span>

                <strong>{{ $user->email }}</strong>

            </div>

            <div class="vtb-account-information-item">

                <span>PHONE NUMBER</span>

                <strong>
                    {{ $user->phone ?: 'Not provided' }}
                </strong>

            </div>

            <div class="vtb-account-information-item">

                <span>SIGN-IN METHOD</span>

                <strong>

                    @if($user->hasGoogleAccount())

                        Google Account

                    @else

                        Email and Password

                    @endif

                </strong>

            </div>

        </div>

    </section>

    <!-- Editorial Closing -->

    <section class="vtb-account-closing">

        <span>VTB</span>

        <h2>Believe in who you are.</h2>

        <p>VICTORY THROUGH BELIEF</p>

    </section>

@endsection