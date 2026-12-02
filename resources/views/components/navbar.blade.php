@php
    $customer = auth()->user();

    $wishlistAuthenticated =
        $customer && $customer->isActive() && $customer->isCustomer() && $customer->hasVerifiedEmail();

    $wishlistUrl = $wishlistAuthenticated ? route('account.wishlist') : route('wishlist.index');

    $wishlistConfig = [
        'authenticated' => (bool) $wishlistAuthenticated,

        'csrfToken' => csrf_token(),

        'pageUrl' => $wishlistUrl,

        'guestProductsUrl' => route('wishlist.products'),

        'summaryUrl' => $wishlistAuthenticated ? route('account.wishlist.summary') : null,

        'storeUrl' => $wishlistAuthenticated ? route('account.wishlist.store') : null,

        'removeUrl' => $wishlistAuthenticated
            ? route('account.wishlist.destroy', [
                'productId' => '__PRODUCT__',
            ])
            : null,

        'clearUrl' => $wishlistAuthenticated ? route('account.wishlist.clear') : null,

        'mergeUrl' => $wishlistAuthenticated ? route('account.wishlist.merge') : null,
    ];

    $accountUrl = $customer
        ? ($customer->hasVerifiedEmail()
            ? route('account.index')
            : route('verification.notice'))
        : route('login');

    $accountInitial = $customer
        ? \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr(trim($customer->name), 0, 1))
        : '';

    $customerLinks = [
        [
            'label' => 'My account',
            'route' => 'account.index',
        ],
        [
            'label' => 'My orders',
            'route' => 'account.orders',
        ],
        [
            'label' => 'My wishlist',
            'route' => 'account.wishlist',
        ],
        [
            'label' => 'Delivery addresses',
            'route' => 'account.addresses',
        ],
        [
            'label' => 'My profile',
            'route' => 'account.profile',
        ],
        [
            'label' => 'Account security',
            'route' => 'account.security',
        ],
    ];

    $navigation = [
        [
            'label' => 'Home',
            'url' => route('home'),
            'active' => request()->routeIs('home'),
        ],
        [
            'label' => 'Shop',
            'url' => route('shop.index'),
            'active' => request()->routeIs('shop.*'),
        ],
        [
            'label' => 'Collection',
            'url' => route('home') . '#collections',
            'active' => false,
        ],
        [
            'label' => 'VTB World',
            'url' => route('home') . '#vtb-world',
            'active' => false,
        ],
        [
            'label' => 'Our Story',
            'url' => route('home') . '#story',
            'active' => false,
        ],
    ];
@endphp

<script type="application/json" id="vtb-wishlist-config">
    {!! json_encode(
        $wishlistConfig,
        JSON_HEX_TAG |
        JSON_HEX_APOS |
        JSON_HEX_AMP |
        JSON_HEX_QUOT |
        JSON_THROW_ON_ERROR
    ) !!}
</script>


<div class="vtb-global-header">

    <!-- ==========================================
         ANNOUNCEMENT BAR
    =========================================== -->

    <div class="vtb-announcement">

        VTB — Victory Through Belief. Built Different.

    </div>


    <!-- ==========================================
         MAIN NAVIGATION
    =========================================== -->

    <header id="site-header" class="vtb-navbar">

        <div class="vtb-navbar-inner">


            <!-- BRAND LOGO -->

            <a href="{{ route('home') }}" class="vtb-navbar-brand" aria-label="VTB Home">

                <img src="{{ asset('images/vtb-logo.png') }}" alt="VTB logo" width="52" height="52">

                <div class="vtb-brand-text">

                    <span class="vtb-brand-name">
                        VTB
                    </span>

                    <span class="vtb-brand-tagline">
                        Victory Through Belief
                    </span>

                </div>

            </a>


            <!-- DESKTOP NAVIGATION -->

            <nav class="vtb-desktop-nav" aria-label="Main navigation">

                @foreach ($navigation as $item)
                    <a href="{{ $item['url'] }}"
                        class="vtb-nav-link
                       {{ $item['active'] ? 'is-active' : '' }}"
                        @if ($item['active']) aria-current="page" @endif>

                        {{ $item['label'] }}

                    </a>
                @endforeach

            </nav>


            <!-- ==========================================
                 NAVIGATION ACTIONS
            =========================================== -->

            <div class="vtb-nav-actions">


                <!-- SEARCH -->

                <a href="{{ route('shop.index') }}#catalogue" class="vtb-nav-icon" aria-label="Search products"
                    title="Search products">

                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">

                        <circle cx="10.8" cy="10.8" r="6.8" />

                        <path d="m16 16 5 5" />

                    </svg>

                </a>


                <!-- ==========================================
                     CUSTOMER ACCOUNT
                =========================================== -->

                <div class="vtb-account-wrapper" id="vtb-nav-account-wrapper">

                    <button type="button" id="vtb-nav-account-toggle"
                        class="vtb-nav-icon vtb-account-icon
                            {{ request()->routeIs('account.*') ? 'is-active' : '' }}"
                        aria-label="Customer account" aria-expanded="false" aria-controls="vtb-nav-account-dropdown"
                        title="My account">

                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">

                            <circle cx="12" cy="7" r="4" />

                            <path d="M4 21v-2a8 8 0 0 1 16 0v2" />

                        </svg>

                        @auth

                            <span class="vtb-nav-account-indicator" aria-hidden="true">
                            </span>

                        @endauth

                    </button>


                    <!-- ACCOUNT DROPDOWN -->

                    <div class="vtb-nav-account-dropdown" id="vtb-nav-account-dropdown" hidden>

                        @auth


                            <!-- AUTHENTICATED CUSTOMER -->

                            <div class="vtb-nav-member">

                                <div class="vtb-nav-member-avatar">

                                    {{ $accountInitial }}

                                </div>

                                <div class="vtb-nav-member-info">

                                    <span>
                                        THE VTB COMMUNITY
                                    </span>

                                    <strong>
                                        {{ $customer->name }}
                                    </strong>

                                    <small>
                                        {{ $customer->email }}
                                    </small>

                                </div>

                            </div>


                            <!-- EMAIL VERIFICATION -->

                            @if (!$customer->hasVerifiedEmail())
                                <div class="vtb-nav-verification-notice">

                                    <p>

                                        Please verify your email address
                                        to access your member space.

                                    </p>

                                    <a href="{{ route('verification.notice') }}">

                                        Verify email ↗

                                    </a>

                                </div>
                            @else
                                <!-- CUSTOMER ACCOUNT LINKS -->

                                <div class="vtb-nav-account-links">

                                    @foreach ($customerLinks as $link)
                                        @if (\Illuminate\Support\Facades\Route::has($link['route']))
                                            <a href="{{ route($link['route']) }}"
                                                class="vtb-nav-account-link
                                               {{ request()->routeIs($link['route']) ? 'is-active' : '' }}"
                                                @if (request()->routeIs($link['route'])) aria-current="page" @endif>

                                                <span>
                                                    {{ $link['label'] }}
                                                </span>

                                                <span aria-hidden="true">
                                                    ↗
                                                </span>

                                            </a>
                                        @endif
                                    @endforeach


                                    <a href="{{ route('cart.index') }}" class="vtb-nav-account-link">

                                        <span>Shopping bag</span>

                                        <span aria-hidden="true">
                                            ↗
                                        </span>

                                    </a>

                                </div>
                            @endif


                            <div class="vtb-nav-account-divider"></div>


                            <!-- SECURE LOGOUT -->

                            <form action="{{ route('logout') }}" method="POST" class="vtb-nav-logout-form">

                                @csrf

                                <button type="submit" class="vtb-nav-logout-button">

                                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none"
                                        stroke="currentColor" stroke-width="1.5" stroke-linecap="round"
                                        stroke-linejoin="round" aria-hidden="true">

                                        <path d="M10 17l5-5-5-5M15 12H3" />

                                        <path d="M12 3h7a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-7" />

                                    </svg>

                                    <span data-logout-label>
                                        Sign out
                                    </span>

                                </button>

                            </form>
                        @else
                            <!-- GUEST CUSTOMER -->

                            <div class="vtb-nav-guest">

                                <span class="vtb-nav-account-eyebrow">

                                    THE VTB COMMUNITY

                                </span>

                                <h2>

                                    Become a

                                    <em>believer.</em>

                                </h2>

                                <p>

                                    Your identity. Your style.
                                    Your personal VTB experience.

                                </p>

                                <a href="{{ route('login') }}" class="vtb-nav-account-primary">

                                    Sign in

                                    <span aria-hidden="true">
                                        ↗
                                    </span>

                                </a>

                                <a href="{{ route('register') }}" class="vtb-nav-account-secondary">

                                    Create an account

                                </a>

                            </div>

                        @endauth


                        <!-- BRAND SIGNATURE -->

                        <div class="vtb-nav-account-signature">

                            VICTORY THROUGH BELIEF

                        </div>

                    </div>


                    <!-- FALLBACK WITHOUT JAVASCRIPT -->

                    <noscript>

                        <a href="{{ $accountUrl }}">

                            My account

                        </a>

                    </noscript>

                </div>


                <!-- ==========================================
                     WISHLIST
                =========================================== -->

                <!-- ==========================================
     WISHLIST
=========================================== -->

                <a href="{{ $wishlistUrl }}" id="vtb-navbar-wishlist"
                    class="vtb-nav-icon
   {{ request()->routeIs('wishlist.index', 'account.wishlist') ? 'is-active' : '' }}"
                    aria-label="Saved products" title="Saved products"
                    @if (request()->routeIs('wishlist.index', 'account.wishlist')) aria-current="page" @endif>

                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">

                        <path
                            d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.7l-1.1-1.1a5.5 5.5 0 0 0-7.8 7.8L12 21l8.8-8.6a5.5 5.5 0 0 0 0-7.8Z" />

                    </svg>

                    <span class="vtb-nav-counter" id="vtb-wishlist-count" aria-hidden="true" hidden>

                        0

                    </span>

                </a>
                </button>


                <!-- ==========================================
                     SHOPPING BAG
                =========================================== -->

                <a href="{{ route('cart.index') }}" id="vtb-navbar-cart"
                    class="vtb-nav-icon vtb-cart-icon
                   {{ request()->routeIs('cart.index') ? 'is-active' : '' }}"
                    data-cart-summary="{{ route('cart.summary') }}" aria-label="Shopping bag" title="Shopping bag"
                    @if (request()->routeIs('cart.index')) aria-current="page" @endif>

                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" aria-hidden="true">

                        <path d="M4 8h16l-1 13H5L4 8Z" />

                        <path d="M9 9V6a3 3 0 0 1 6 0v3" />

                    </svg>

                    <span class="vtb-nav-counter" id="vtb-navbar-cart-count" aria-hidden="true" hidden>

                        0

                    </span>

                </a>


                <!-- ==========================================
                     MOBILE MENU BUTTON
                =========================================== -->

                <button type="button" id="vtb-menu-toggle" class="vtb-nav-icon vtb-menu-toggle"
                    aria-label="Open menu" aria-expanded="false" aria-controls="vtb-mobile-menu">

                    <span></span>

                    <span></span>

                </button>

            </div>

        </div>


        <!-- ==========================================
             MOBILE NAVIGATION
        =========================================== -->

        <nav id="vtb-mobile-menu" class="vtb-mobile-menu" aria-label="Mobile navigation" inert>

            <div class="vtb-mobile-menu-inner">

                <p class="vtb-menu-label">

                    Discover VTB

                </p>


                <!-- MAIN MOBILE LINKS -->

                @foreach ($navigation as $item)
                    <a href="{{ $item['url'] }}"
                        class="vtb-mobile-link
                       {{ $item['active'] ? 'is-active' : '' }}"
                        @if ($item['active']) aria-current="page" @endif>

                        <span>
                            {{ $item['label'] }}
                        </span>

                        <span class="vtb-mobile-arrow">

                            ↗

                        </span>

                    </a>
                @endforeach


                <!-- ==========================================
                     MOBILE CUSTOMER ACCOUNT
                =========================================== -->

                <div class="vtb-mobile-account-section">

                    @auth

                        <div class="vtb-mobile-member">

                            <div class="vtb-nav-member-avatar">

                                {{ $accountInitial }}

                            </div>

                            <div class="vtb-nav-member-info">

                                <span>

                                    VTB COMMUNITY MEMBER

                                </span>

                                <strong>

                                    {{ $customer->name }}

                                </strong>

                            </div>

                        </div>


                        <a href="{{ $accountUrl }}"
                            class="vtb-mobile-link
                           {{ request()->routeIs('account.*') ? 'is-active' : '' }}">

                            <span>

                                {{ $customer->hasVerifiedEmail() ? 'My Account' : 'Verify Email' }}

                            </span>

                            <span class="vtb-mobile-arrow">

                                ↗

                            </span>

                        </a>


                        @if ($customer->hasVerifiedEmail())
                            @foreach ($customerLinks as $link)
                                @if ($link['route'] !== 'account.index' && \Illuminate\Support\Facades\Route::has($link['route']))
                                    <a href="{{ route($link['route']) }}"
                                        class="vtb-mobile-link
                                       {{ request()->routeIs($link['route']) ? 'is-active' : '' }}"
                                        @if (request()->routeIs($link['route'])) aria-current="page" @endif>

                                        <span>
                                            {{ $link['label'] }}
                                        </span>

                                        <span class="vtb-mobile-arrow">
                                            ↗
                                        </span>

                                    </a>
                                @endif
                            @endforeach
                        @endif


                        <!-- MOBILE LOGOUT -->

                        <form action="{{ route('logout') }}" method="POST" class="vtb-nav-logout-form">

                            @csrf

                            <button type="submit" class="vtb-mobile-signout">

                                <span data-logout-label>
                                    Sign out
                                </span>

                                <span aria-hidden="true">
                                    ↗
                                </span>

                            </button>

                        </form>
                    @else
                        <!-- MOBILE GUEST LINKS -->

                        <a href="{{ route('login') }}" class="vtb-mobile-link">

                            <span>Sign In</span>

                            <span class="vtb-mobile-arrow">
                                ↗
                            </span>

                        </a>

                        <a href="{{ route('register') }}" class="vtb-mobile-link">

                            <span>Join VTB</span>

                            <span class="vtb-mobile-arrow">
                                ↗
                            </span>

                        </a>

                    @endauth

                </div>


                <!-- ==========================================
                     MOBILE SHOPPING BAG
                =========================================== -->

                <a href="{{ route('cart.index') }}"
                    class="vtb-mobile-link
                   {{ request()->routeIs('cart.index') ? 'is-active' : '' }}"
                    @if (request()->routeIs('cart.index')) aria-current="page" @endif>

                    <span>

                        Shopping Bag

                        <small id="vtb-mobile-cart-count" class="vtb-mobile-cart-count" hidden>

                            (0)

                        </small>

                    </span>

                    <span class="vtb-mobile-arrow">

                        ↗

                    </span>

                </a>


                <a href="{{ $wishlistUrl }}"
                    class="vtb-mobile-link
   {{ request()->routeIs('wishlist.index', 'account.wishlist') ? 'is-active' : '' }}">

                    <span>

                        Wishlist

                        <small class="vtb-mobile-cart-count">
                            (<span data-wishlist-count>0</span>)
                        </small>

                    </span>

                    <span class="vtb-mobile-arrow">

                        ↗

                    </span>

                </a>


                <!-- MOBILE FOOTER -->

                <div class="vtb-mobile-menu-footer">

                    Victory Through Belief.<br>

                    Built Different.

                </div>

            </div>

        </nav>

    </header>

</div>


<!-- ==========================================
     MOBILE NAVIGATION OVERLAY
=========================================== -->

<div id="vtb-nav-overlay" class="vtb-nav-overlay" aria-hidden="true">
</div>


<!-- ==========================================
     NAVIGATION NOTIFICATIONS
=========================================== -->

<div id="vtb-nav-toast" class="vtb-nav-toast" role="status" aria-live="polite">
</div>


<!-- ==========================================
     VTB GLOBAL NAVIGATION JAVASCRIPT
=========================================== -->

<script>
    document.addEventListener('DOMContentLoaded', () => {


        /* ==========================================
           DOM ELEMENTS
        ========================================== */

        const get = id => document.getElementById(id);

        const toggle = get('vtb-menu-toggle');

        const menu = get('vtb-mobile-menu');

        const overlay = get('vtb-nav-overlay');

      
        const cartButton = get('vtb-navbar-cart');

        const cartCount = get('vtb-navbar-cart-count');

        const mobileCartCount = get('vtb-mobile-cart-count');

        const toast = get('vtb-nav-toast');


        // Customer account elements.

        const accountWrapper = get('vtb-nav-account-wrapper');

        const accountToggle = get('vtb-nav-account-toggle');

        const accountDropdown = get('vtb-nav-account-dropdown');


        /* ==========================================
           NAVIGATION STATE
        ========================================== */

        let toastTimer = null;

        let cartRequestController = null;

        let cartRequestVersion = 0;

        let currentCartCount = null;

        let cartAnimationTimer = null;

        let lastCartRefresh = 0;

        let accountOpen = false;

        let logoutSubmitting = false;

        const reducedMotion = window.matchMedia(
            '(prefers-reduced-motion: reduce)'
        );

        const desktopViewport = window.matchMedia(
            '(min-width: 1024px)'
        );


        /* ==========================================
           CUSTOMER ACCOUNT DROPDOWN
        ========================================== */

        function setAccountOpen(open, restoreFocus = false) {

            if (
                !accountWrapper ||
                !accountToggle ||
                !accountDropdown
            ) {

                return;

            }

            accountOpen = open;

            accountDropdown.hidden = !open;

            accountWrapper.classList.toggle(
                'is-open',
                open
            );

            accountToggle.setAttribute(
                'aria-expanded',
                String(open)
            );

            if (!open && restoreFocus) {

                accountToggle.focus();

            }

        }


        /* ==========================================
           MOBILE NAVIGATION
        ========================================== */

        function setMenu(open) {

            if (!toggle || !menu || !overlay) return;

            if (open) {

                setAccountOpen(false);

            }

            toggle.classList.toggle(
                'is-open',
                open
            );

            menu.classList.toggle(
                'is-open',
                open
            );

            overlay.classList.toggle(
                'is-open',
                open
            );

            toggle.setAttribute(
                'aria-expanded',
                String(open)
            );

            toggle.setAttribute(
                'aria-label',
                open ? 'Close menu' : 'Open menu'
            );

            menu.inert = !open;

        }


        /* ==========================================
           MOBILE MENU EVENTS
        ========================================== */

        toggle?.addEventListener('click', () => {

            if (!menu) return;

            setMenu(
                !menu.classList.contains('is-open')
            );

        });


        overlay?.addEventListener('click', () => {

            setMenu(false);

        });


        menu?.querySelectorAll('a').forEach(link => {

            link.addEventListener('click', () => {

                setMenu(false);

            });

        });


        /* ==========================================
           ACCOUNT TOGGLE EVENT
        ========================================== */

        accountToggle?.addEventListener('click', () => {

            const shouldOpen = !accountOpen;

            if (shouldOpen) {

                setMenu(false);

            }

            setAccountOpen(shouldOpen);

        });


        /* ==========================================
           CLOSE ACCOUNT WHEN CLICKING OUTSIDE
        ========================================== */

        document.addEventListener('click', event => {

            if (
                accountOpen &&
                accountWrapper &&
                !accountWrapper.contains(event.target)
            ) {

                setAccountOpen(false);

            }

        });


        /* ==========================================
           ACCOUNT KEYBOARD FOCUS
        ========================================== */

        accountWrapper?.addEventListener(
            'focusout',
            event => {

                if (
                    accountOpen &&
                    event.relatedTarget &&
                    !accountWrapper.contains(event.relatedTarget)
                ) {

                    setAccountOpen(false);

                }

            }
        );


        /* ==========================================
           ACCOUNT NAVIGATION LINKS
        ========================================== */

        accountDropdown?.querySelectorAll('a')
            .forEach(link => {

                link.addEventListener('click', event => {

                    if (
                        event.ctrlKey ||
                        event.metaKey ||
                        event.shiftKey ||
                        event.altKey
                    ) {

                        return;

                    }

                    setAccountOpen(false);

                });

            });


        /* ==========================================
           KEYBOARD ACCESSIBILITY
        ========================================== */

        document.addEventListener('keydown', event => {

            if (event.key !== 'Escape') return;

            if (accountOpen) {

                event.preventDefault();

                setAccountOpen(false, true);

                return;

            }

            if (menu?.classList.contains('is-open')) {

                event.preventDefault();

                setMenu(false);

                toggle?.focus();

            }

        });


        /* ==========================================
           RESPONSIVE NAVIGATION
        ========================================== */

        desktopViewport.addEventListener(
            'change',
            () => {

                setMenu(false);

                setAccountOpen(false);

            }
        );


        /* ==========================================
           SECURE LOGOUT SUBMISSION
        ========================================== */

        const logoutForms = document.querySelectorAll(
            '.vtb-nav-logout-form'
        );

        const logoutButtons = new Map();

        logoutForms.forEach(form => {

            form.addEventListener('submit', event => {

                if (event.defaultPrevented) return;

                if (logoutSubmitting) {

                    event.preventDefault();

                    return;

                }

                logoutSubmitting = true;

                logoutForms.forEach(logoutForm => {

                    const button = logoutForm.querySelector(
                        'button[type="submit"]'
                    );

                    if (!button) return;

                    const label = button.querySelector(
                        '[data-logout-label]'
                    );

                    logoutButtons.set(button, {

                        disabled: button.disabled,

                        label: label,

                        text: label?.textContent ?? ''

                    });

                    button.disabled = true;

                    if (label) {

                        label.textContent = 'Signing out...';

                    }

                });

            });

        });


        function resetLogoutState() {

            logoutSubmitting = false;

            logoutButtons.forEach((state, button) => {

                button.disabled = state.disabled;

                if (state.label) {

                    state.label.textContent = state.text;

                }

            });

            logoutButtons.clear();

        }


      

        /* ==========================================
           NAVIGATION NOTIFICATIONS
        ========================================== */

        function showToast(message) {

            if (!toast) return;

            clearTimeout(toastTimer);

            toast.textContent = message;

            toast.classList.add('is-visible');

            toastTimer = setTimeout(() => {

                toast.classList.remove('is-visible');

            }, 2800);

        }



        /* ==========================================
           VALIDATE SHOPPING BAG COUNT
        ========================================== */

        function validCartCount(count) {

            return (

                Number.isSafeInteger(count) &&

                count >= 0

            );

        }


        /* ==========================================
           SHOPPING BAG COUNTER ANIMATION
        ========================================== */

        function animateCartCounter() {

            if (!cartCount || reducedMotion.matches) return;

            clearTimeout(cartAnimationTimer);

            cartCount.classList.remove(
                'is-count-updated'
            );

            // Restart the animation.

            void cartCount.offsetWidth;

            cartCount.classList.add(
                'is-count-updated'
            );

            cartAnimationTimer = setTimeout(() => {

                cartCount.classList.remove(
                    'is-count-updated'
                );

            }, 400);

        }


        /* ==========================================
           UPDATE SHOPPING BAG COUNTER
        ========================================== */

        function updateCartCount(count, animate = false) {

            if (!validCartCount(count)) return;

            const previousCount = currentCartCount;

            currentCartCount = count;

            const displayCount = count > 99

                ?
                '99+'

                :
                String(count);


            // Desktop and mobile navbar icon.

            if (cartCount) {

                cartCount.textContent = displayCount;

                cartCount.hidden = false;

                cartCount.classList.toggle(

                    'is-empty',

                    count === 0

                );

            }


            // Mobile navigation link.

            if (mobileCartCount) {

                mobileCartCount.textContent =

                    `(${displayCount})`;

                mobileCartCount.hidden = false;

            }


            // Accessible description.

            const description =

                `Shopping bag, ${count} ${count === 1 ? 'item' : 'items'}`;


            cartButton?.setAttribute(

                'aria-label',

                description

            );


            cartButton?.setAttribute(

                'title',

                description

            );


            cartButton?.classList.remove(

                'is-count-unavailable'

            );


            // Animate only when the count changes.

            if (

                animate &&

                previousCount !== null &&

                previousCount !== count

            ) {

                animateCartCounter();

            }

        }


        /* ==========================================
           CART ENDPOINT VALIDATION
        ========================================== */

        function getCartSummaryUrl() {

            const value =

                cartButton?.dataset.cartSummary;

            if (!value) return null;

            try {

                const url = new URL(

                    value,

                    window.location.origin

                );

                if (

                    url.origin !== window.location.origin ||

                    !['http:', 'https:'].includes(url.protocol)

                ) {

                    return null;

                }

                return url.href;

            } catch {

                return null;

            }

        }


        /* ==========================================
           CANCEL OUTDATED CART REQUESTS
        ========================================== */

        function cancelCartRequest() {

            cartRequestVersion++;

            if (cartRequestController) {

                cartRequestController.abort();

                cartRequestController = null;

            }

        }


        /* ==========================================
           HANDLE UNAVAILABLE CART COUNT
        ========================================== */

        function markCartCountUnavailable() {

            cartButton?.classList.add(

                'is-count-unavailable'

            );

            cartButton?.setAttribute(

                'aria-label',

                'Shopping bag, item count unavailable'

            );

            cartButton?.setAttribute(

                'title',

                'Open your shopping bag'

            );

            if (cartCount) {

                cartCount.hidden = true;

            }

            if (mobileCartCount) {

                mobileCartCount.hidden = true;

            }

            currentCartCount = null;

        }


        /* ==========================================
           FETCH SHOPPING BAG FROM LARAVEL
        ========================================== */

        async function refreshCartCount() {

            if (!cartButton) return;

            const url = getCartSummaryUrl();

            if (!url) {

                markCartCountUnavailable();

                return;

            }

            cancelCartRequest();

            const requestVersion = cartRequestVersion;

            const controller = new AbortController();

            cartRequestController = controller;

            lastCartRefresh = Date.now();

            const timeout = setTimeout(() => {

                controller.abort();

            }, 10000);

            try {

                const response = await fetch(url, {

                    method: 'GET',

                    credentials: 'same-origin',

                    cache: 'no-store',

                    redirect: 'error',

                    signal: controller.signal,

                    headers: {

                        'Accept': 'application/json',

                        'X-Requested-With': 'XMLHttpRequest'

                    }

                });

                if (!response.ok) {

                    throw new Error(

                        'Unable to retrieve shopping bag.'

                    );

                }

                const data = await response.json();

                if (

                    data.success !== true ||

                    !validCartCount(data.cart?.item_count)

                ) {

                    throw new Error(

                        'Invalid shopping bag response.'

                    );

                }


                // Ignore outdated responses.

                if (

                    requestVersion !== cartRequestVersion

                ) return;


                updateCartCount(

                    data.cart.item_count,

                    false

                );

            } catch {

                // A newer cart event may have cancelled
                // this request intentionally.

                if (

                    requestVersion !== cartRequestVersion

                ) return;


                markCartCountUnavailable();

            } finally {

                clearTimeout(timeout);

                if (

                    cartRequestController === controller

                ) {

                    cartRequestController = null;

                }

            }

        }


        /* ==========================================
           REAL-TIME SHOPPING BAG EVENTS
        ========================================== */

        window.addEventListener(

            'vtb:cart-updated',

            event => {

                const count =

                    event.detail?.cart?.item_count ??

                    event.detail?.itemCount;

                if (!validCartCount(count)) {

                    refreshCartCount();

                    return;

                }


                // Prevent an older GET response from
                // overwriting a newer cart update.

                cancelCartRequest();

                updateCartCount(count, true);

                lastCartRefresh = Date.now();

            }

        );


        /* ==========================================
           REFRESH WHEN RETURNING TO THE WEBSITE
        ========================================== */

        document.addEventListener(

            'visibilitychange',

            () => {

                if (

                    document.visibilityState === 'visible' &&

                    Date.now() - lastCartRefresh > 1500

                ) {

                    refreshCartCount();

                }

            }

        );


        /* ==========================================
           BROWSER BACK NAVIGATION
        ========================================== */

        window.addEventListener('pageshow', event => {

            resetLogoutState();

            setAccountOpen(false);

            setMenu(false);

            if (event.persisted) {

                // Refresh server-rendered account information
                // after restoration from the back-forward cache.

                window.location.reload();

            }

        });


        /* ==========================================
           REFRESH AFTER RECONNECTING
        ========================================== */

        window.addEventListener('online', () => {

            refreshCartCount();

        });


        /* ==========================================
           INITIALIZE ACCOUNT NAVIGATION
        ========================================== */

        setAccountOpen(false);

        setMenu(false);


        /* ==========================================
           INITIALIZE SHOPPING BAG
        ========================================== */

        if (

            validCartCount(

                window.VTBCart?.item_count

            )

        ) {

            // The shopping bag page already contains
            // authoritative server-rendered cart data.

            updateCartCount(

                window.VTBCart.item_count,

                false

            );

            lastCartRefresh = Date.now();

        } else {

            refreshCartCount();

        }

    });
</script>
