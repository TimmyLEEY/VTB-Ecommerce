<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <meta name="referrer" content="no-referrer">

    <meta name="csrf-token" content="{{ csrf_token() }}">

    <meta name="robots" content="noindex, nofollow">

    <meta name="theme-color" content="#F6F5F2">

    <title>@yield('title', 'Your Account') — VTB</title>

    <link rel="icon" type="image/png" href="{{ asset('images/vtb-logo.png') }}">

    @vite(['resources/css/app.css', 'resources/css/auth.css', 'resources/js/auth.js'])

</head>

<body class="vtb-auth-page">

    <main class="vtb-auth-shell">

        {{-- Editorial Campaign Panel --}}

        <aside class="vtb-auth-editorial">

            <img src="{{ asset('images/vtb-campaign.jpg') }}" alt="VTB fashion campaign" class="vtb-auth-campaign-image"
                fetchpriority="high">

            <div class="vtb-auth-editorial-overlay"></div>

            <div class="vtb-auth-editorial-top">

                <a href="{{ route('home') }}" class="vtb-auth-editorial-brand">

                    <img src="{{ asset('images/vtb-logo.png') }}" alt="VTB">

                    <span>VICTORY THROUGH BELIEF</span>

                </a>

                <span class="vtb-auth-edition">
                    THE VTB EXPERIENCE
                </span>

            </div>

            <div class="vtb-auth-editorial-content">

                <span class="vtb-auth-eyebrow">
                    BEYOND THE ORDINARY
                </span>

                <h2>
                    Belief is<br>
                    <em>everything.</em>
                </h2>

                <p>
                    More than clothing. An expression of identity,
                    confidence and the courage to be different.
                </p>

                <div class="vtb-auth-editorial-line"></div>

                <span class="vtb-auth-editorial-caption">
                    VICTORY THROUGH BELIEF
                </span>

            </div>

            <div class="vtb-auth-editorial-bottom">

                <span>VTB®</span>

                <span>DESIGNED FOR THE BELIEVERS.</span>

            </div>

        </aside>


        {{-- Authentication Panel --}}

        <section class="vtb-auth-main">

            <header class="vtb-auth-header">

                <a href="{{ route('home') }}" class="vtb-auth-back">

                    <svg width="19" height="19" viewBox="0 0 24 24" fill="none" aria-hidden="true">

                        <path d="M19 12H5M12 19L5 12L12 5" stroke="currentColor" stroke-width="1.5"
                            stroke-linecap="round" stroke-linejoin="round" />

                    </svg>

                    Back to store

                </a>

                <span class="vtb-auth-header-label">
                    YOUR VTB ACCOUNT
                </span>

            </header>


            <div class="vtb-auth-content">

                <div class="vtb-auth-form-container">

                    {{-- Brand --}}

                    <a href="{{ route('home') }}" class="vtb-auth-logo">

                        <img src="{{ asset('images/vtb-logo.png') }}" alt="VTB">

                    </a>


                    {{-- Success Messages --}}

                    @if (session('success'))
                        <div class="vtb-auth-alert vtb-auth-alert-success" role="status">

                            {{ session('success') }}

                        </div>
                    @endif


                    {{-- Warning Messages --}}

                    @if (session('warning'))
                        <div class="vtb-auth-alert vtb-auth-alert-warning" role="alert">

                            {{ session('warning') }}

                        </div>
                    @endif


                    {{-- Shopping Bag Warnings --}}

                    @if (session('cart_warnings'))

                        <div class="vtb-auth-alert vtb-auth-alert-warning" role="alert">

                            <strong>
                                Shopping bag update
                            </strong>

                            <ul>

                                @foreach (session('cart_warnings') as $warning)
                                    <li>{{ $warning }}</li>
                                @endforeach

                            </ul>

                            <a href="{{ route('cart.index') }}">
                                Review shopping bag
                            </a>

                        </div>

                    @endif


                    {{-- Validation Errors --}}

                    @if ($errors->any())

                        <div class="vtb-auth-alert vtb-auth-alert-error" role="alert">

                            <strong>
                                Please review the following:
                            </strong>

                            <ul>

                                @foreach ($errors->all() as $error)
                                    <li>{{ $error }}</li>
                                @endforeach

                            </ul>

                        </div>

                    @endif


                    {{-- Individual Page Content --}}

                    @yield('content')

                </div>

            </div>


            {{-- Authentication Footer --}}

            <footer class="vtb-auth-footer">

                <span>
                    © {{ date('Y') }} VTB.
                    All rights reserved.
                </span>

                <div class="vtb-auth-secure">

                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" aria-hidden="true">

                        <rect x="5" y="10" width="14" height="11" rx="2" stroke="currentColor"
                            stroke-width="1.5" />

                        <path d="M8 10V7a4 4 0 0 1 8 0v3" stroke="currentColor" stroke-width="1.5" />

                    </svg>

                    {{ request()->isSecure() ? 'Secure connection' : 'Development environment' }}

                </div>

            </footer>

        </section>

    </main>


    {{-- Branded Loading Overlay --}}

    <div id="vtb-auth-loader" class="vtb-auth-loader" role="status" aria-live="polite" hidden>

        <div class="vtb-auth-loader-content">

            <img src="{{ asset('images/vtb-logo.png') }}" alt="VTB">

            <div class="vtb-auth-loader-progress">

                <span></span>

            </div>

            <p id="vtb-auth-loader-message">
                Please wait...
            </p>

        </div>

    </div>

    @stack('scripts')

</body>

</html>
