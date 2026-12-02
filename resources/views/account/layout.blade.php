<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <meta name="csrf-token"
          content="{{ csrf_token() }}">

    <meta name="robots" content="noindex, nofollow">

    <meta name="referrer" content="no-referrer">

    <meta name="theme-color" content="#f6f5f2">

    <title>@yield('title', 'My Account') — VTB</title>

    <link rel="icon"
          href="{{ asset('images/vtb-logo.png') }}">

    @vite([
        'resources/css/app.css',
        'resources/css/account.css',
        'resources/js/app.js',
        'resources/js/account.js'
    ])

</head>

<body class="vtb-account-page">

    <x-navbar />

    @php
        $customer = auth()->user();

        $initial = \Illuminate\Support\Str::upper(
            \Illuminate\Support\Str::substr(
                trim($customer->name), 0, 1
            )
        );

        $accountLinks = [
            [
                'label' => 'Overview',
                'route' => 'account.index',
                'icon' => 'dashboard',
            ],
            [
                'label' => 'My orders',
                'route' => 'account.orders',
                'icon' => 'orders',
            ],
            [
                'label' => 'Wishlist',
                'route' => 'account.wishlist',
                'icon' => 'heart',
            ],
            [
                'label' => 'Delivery addresses',
                'route' => 'account.addresses',
                'icon' => 'location',
            ],
            [
                'label' => 'My profile',
                'route' => 'account.profile',
                'icon' => 'user',
            ],
            [
                'label' => 'Account security',
                'route' => 'account.security',
                'icon' => 'shield',
            ],
        ];
    @endphp

    <main class="vtb-account-container">

        <!-- Breadcrumb -->

        <div class="vtb-account-breadcrumb">

            <a href="{{ route('home') }}">Home</a>

            <span>/</span>

            <span>My Account</span>

        </div>

        <!-- Page Heading -->

        <header class="vtb-account-page-heading">

            <div>

                <span class="vtb-account-eyebrow">
                    THE VTB COMMUNITY
                </span>

                <h1>Member Space.</h1>

                <p>
                    A space that belongs entirely to you.
                </p>

            </div>

            <a href="{{ route('shop.index') }}"
               class="vtb-account-outline-button">

                Continue shopping

                <span aria-hidden="true">↗</span>

            </a>

        </header>

        <!-- Mobile Navigation -->

        <button type="button"
                class="vtb-account-mobile-toggle"
                id="vtb-account-mobile-toggle"
                aria-controls="vtb-account-sidebar"
                aria-expanded="false">

            <span>Account navigation</span>

            <svg width="22" height="22"
                 viewBox="0 0 24 24"
                 fill="none"
                 aria-hidden="true">

                <path d="M4 6h16M4 12h16M4 18h16"
                      stroke="currentColor"
                      stroke-width="1.5"
                      stroke-linecap="round"/>

            </svg>

        </button>

        <div class="vtb-account-layout">

            <!-- Account Sidebar -->

            <aside class="vtb-account-sidebar"
                   id="vtb-account-sidebar">

                <div class="vtb-account-member">

                    <div class="vtb-account-avatar">

                        {{ $initial }}

                    </div>

                    <div class="vtb-account-member-details">

                        <strong>{{ $customer->name }}</strong>

                        <span>VTB MEMBER</span>

                    </div>

                </div>

                <div class="vtb-account-sidebar-label">
                    YOUR ACCOUNT
                </div>

                <nav class="vtb-account-navigation"
                     aria-label="Customer account">

                    @foreach($accountLinks as $link)

                        @php
                            $available =
                                \Illuminate\Support\Facades\Route::has(
                                    $link['route']
                                );

                            $active = request()->routeIs(
                                $link['route']
                            );
                        @endphp

                        @if($available)

                            <a href="{{ route($link['route']) }}"
                               class="vtb-account-nav-link
                               {{ $active ? 'is-active' : '' }}"
                               @if($active)
                                   aria-current="page"
                               @endif>

                        @else

                            <span class="vtb-account-nav-link
                                         is-unavailable"
                                  aria-disabled="true">

                        @endif

                            <svg width="20" height="20"
                                 viewBox="0 0 24 24"
                                 fill="none"
                                 stroke="currentColor"
                                 stroke-width="1.5"
                                 stroke-linecap="round"
                                 stroke-linejoin="round"
                                 aria-hidden="true">

                                @switch($link['icon'])

                                    @case('dashboard')

                                        <rect x="3" y="3"
                                              width="7" height="7"
                                              rx="1"/>

                                        <rect x="14" y="3"
                                              width="7" height="7"
                                              rx="1"/>

                                        <rect x="3" y="14"
                                              width="7" height="7"
                                              rx="1"/>

                                        <rect x="14" y="14"
                                              width="7" height="7"
                                              rx="1"/>

                                        @break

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

                                    @case('user')

                                        <circle cx="12" cy="8" r="4"/>

                                        <path d="M4 21v-2a8 8 0 0 1 16 0v2"/>

                                        @break

                                    @case('shield')

                                        <path d="M12 22s8-4 8-11V5l-8-3-8 3v6c0 7 8 11 8 11z"/>

                                        <path d="m9 12 2 2 4-4"/>

                                        @break

                                @endswitch

                            </svg>

                            <span>{{ $link['label'] }}</span>

                            @unless($available)

                                <small>Soon</small>

                            @endunless

                        @if($available)
                            </a>
                        @else
                            </span>
                        @endif

                    @endforeach

                </nav>

                <div class="vtb-account-sidebar-divider"></div>

                <a href="{{ route('cart.index') }}"
                   class="vtb-account-nav-link">

                    <svg width="20" height="20"
                         viewBox="0 0 24 24"
                         fill="none"
                         stroke="currentColor"
                         stroke-width="1.5"
                         aria-hidden="true">

                        <path d="M5 8h14l2 13H3L5 8z"/>

                        <path d="M8 9V6a4 4 0 0 1 8 0v3"/>

                    </svg>

                    <span>Shopping bag</span>

                </a>

                <form action="{{ route('logout') }}"
                      method="POST"
                      data-account-form
                      data-loading-message="Signing you out...">

                    @csrf

                    <button type="submit"
                            class="vtb-account-nav-link
                                   vtb-account-signout">

                        <svg width="20" height="20"
                             viewBox="0 0 24 24"
                             fill="none"
                             stroke="currentColor"
                             stroke-width="1.5"
                             stroke-linecap="round"
                             stroke-linejoin="round"
                             aria-hidden="true">

                            <path d="M10 17l5-5-5-5M15 12H3"/>

                            <path d="M12 3h7a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-7"/>

                        </svg>

                        <span>Sign out</span>

                    </button>

                </form>

                <div class="vtb-account-sidebar-signature">

                    <span>VTB</span>

                    <p>VICTORY THROUGH BELIEF</p>

                </div>

            </aside>

            <!-- Dynamic Page Content -->

            <section class="vtb-account-content">

                @if(session('success'))

                    <div class="vtb-account-alert
                                vtb-account-alert-success"
                         role="status">

                        {{ session('success') }}

                    </div>

                @endif

                @if(session('warning'))

                    <div class="vtb-account-alert
                                vtb-account-alert-warning"
                         role="status">

                        {{ session('warning') }}

                    </div>

                @endif

                @if(session('cart_warnings'))

                    <div class="vtb-account-alert
                                vtb-account-alert-warning">

                        <strong>Shopping bag update</strong>

                        @foreach(session('cart_warnings') as $warning)

                            <p>{{ $warning }}</p>

                        @endforeach

                        <a href="{{ route('cart.index') }}">
                            Review your shopping bag
                        </a>

                    </div>

                @endif

                @if($errors->any())

                    <div class="vtb-account-alert
                                vtb-account-alert-error"
                         role="alert">

                        @foreach($errors->all() as $error)

                            <p>{{ $error }}</p>

                        @endforeach

                    </div>

                @endif

                @yield('content')

            </section>

        </div>

    </main>

    <x-footer />

    <!-- Branded Loading Overlay -->

    <div class="vtb-account-loader"
         id="vtb-account-loader"
         role="status"
         aria-live="polite"
         hidden>

        <div class="vtb-account-loader-content">

            <img src="{{ asset('images/vtb-logo.png') }}"
                 alt="VTB">

            <div class="vtb-account-loader-progress">
                <span></span>
            </div>

            <p id="vtb-account-loader-message">
                Please wait...
            </p>

        </div>

    </div>

    @stack('scripts')

</body>

</html>