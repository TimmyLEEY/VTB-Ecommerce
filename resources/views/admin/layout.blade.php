<!DOCTYPE html>
<html lang="en">
<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="same-origin">
    <meta name="theme-color" content="#141414">

    <title>@yield('title', 'Dashboard') | VTB Admin</title>

    <link rel="stylesheet" href="{{ asset('css/admin.css') }}">

    <link rel="stylesheet" href="{{ asset('css/admin-loader.css') }}">

    @stack('styles')

</head>

<body>

@php

    $adminUser = auth()->user();

    /*
    |--------------------------------------------------------------------------
    | Administrator Navigation
    |--------------------------------------------------------------------------
    */

    $navigation = [

        'WORKSPACE' => [
            ['Dashboard', 'layout-dashboard', 'admin.dashboard'],
        ],

        'COMMERCE' => [
            ['Products', 'shirt', 'admin.products.index'],
            ['Categories & Collections', 'layers', 'admin.categories.index'],
            ['Inventory', 'boxes', 'admin.inventory.index'],
            ['Orders', 'shopping-bag', 'admin.orders.index'],
            ['Shipping & Delivery', 'truck', 'admin.shipping.index'],
        ],

        'FINANCE' => [
            ['Payments', 'credit-card', 'admin.payments.index'],
            ['Refunds', 'rotate-ccw', 'admin.refunds.index'],
            ['Financial Reports', 'chart-no-axes-combined', 'admin.reports.index'],
        ],

        'COMMUNITY' => [
            ['Customers', 'users', 'admin.customers.index'],
            ['Influencers', 'user-round', 'admin.influencers.index'],
            ['Commissions', 'wallet', 'admin.commissions.index'],
        ],

        'MARKETING' => [
            ['Discounts & Coupons', 'ticket-percent', 'admin.coupons.index'],
            ['Product Reviews', 'star', 'admin.reviews.index'],
            ['Newsletters', 'mail', 'admin.newsletters.index'],
            ['Photo Gallery', 'images', 'admin.gallery.index'],
        ],

        'SYSTEM' => [
            ['Administrators & Permissions', 'shield-check', 'admin.administrators.index'],
            ['Account Security', 'lock-keyhole', 'admin.security.index'],
            ['Website Settings', 'settings', 'admin.settings.index'],
            ['Activity Logs', 'history', 'admin.activity.index'],
        ],

    ];


    /*
    |--------------------------------------------------------------------------
    | Navigation Permission Mapping
    |--------------------------------------------------------------------------
    */

    $navigationPermissions = [

        'admin.dashboard' => 'dashboard.view',

        'admin.products.index' => 'products.manage',

        'admin.categories.index' => 'categories.manage',

        'admin.inventory.index' => 'inventory.manage',

        'admin.orders.index' => 'orders.manage',

        'admin.shipping.index' => 'shipping.manage',

        'admin.payments.index' => 'payments.view',

        'admin.refunds.index' => 'refunds.manage',

        'admin.reports.index' => 'reports.view',

        'admin.customers.index' => 'customers.manage',

        'admin.influencers.index' => 'influencers.manage',

        'admin.commissions.index' => 'commissions.manage',

        'admin.coupons.index' => 'coupons.manage',

        'admin.reviews.index' => 'reviews.manage',

        'admin.newsletters.index' => 'newsletters.manage',

        'admin.gallery.index' => 'gallery.manage',

        'admin.settings.index' => 'settings.manage',

    ];


    /*
    |--------------------------------------------------------------------------
    | Filter Navigation Based on Permissions
    |--------------------------------------------------------------------------
    */

    $visibleNavigation = [];

    foreach ($navigation as $group => $links) {

        $visibleLinks = [];

        foreach ($links as $link) {

            [$label, $icon, $routeName] = $link;

            $canAccess = $adminUser->isOwner()

                || $routeName === 'admin.security.index'

                || (
                    isset($navigationPermissions[$routeName])

                    && $adminUser->hasAdminPermission(
                        $navigationPermissions[$routeName]
                    )
                );

            if (!$canAccess) {

                continue;

            }

            /*
             * Only the owner sees upcoming modules.
             * Other administrators see available modules
             * for which they have permission.
             */

            if (
                !$adminUser->isOwner()
                && !Route::has($routeName)
            ) {

                continue;

            }

            $visibleLinks[] = $link;

        }

        if (!empty($visibleLinks)) {

            $visibleNavigation[$group] = $visibleLinks;

        }

    }


    /*
    |--------------------------------------------------------------------------
    | Administrator Role Label
    |--------------------------------------------------------------------------
    */

    $adminRoleLabel = match ($adminUser->admin_role) {

        'owner' => 'Store Owner',

        'admin' => 'Administrator',

        'staff' => 'Staff Member',

        default => 'Unassigned',

    };


    /*
    |--------------------------------------------------------------------------
    | Workspace Home Destination
    |--------------------------------------------------------------------------
    */

    $workspaceHome = $adminUser->hasAdminPermission(
        'dashboard.view'
    )

        ? route('admin.dashboard')

        : route('admin.security.index');

@endphp


<div class="va-shell">

    <div class="va-overlay" id="va-overlay"></div>


    {{-- ADMINISTRATOR SIDEBAR --}}

    <aside class="va-sidebar" id="va-sidebar">

        <div class="va-sidebar-brand">

            <a href="{{ $workspaceHome }}"
               class="va-logo"
               data-loader-message="Opening workspace...">

                VTB<span>.</span>

            </a>

            <span class="va-brand-caption">

                MANAGEMENT SUITE

            </span>

        </div>


        {{-- NAVIGATION --}}

        <nav class="va-navigation"
             aria-label="Administration">

            @foreach($visibleNavigation as $group => $links)

                <div class="va-nav-group">

                    <span class="va-nav-label">

                        {{ $group }}

                    </span>

                    @foreach($links as [$label, $icon, $routeName])

                        @php

                            $available = Route::has($routeName);

                            $active = request()->routeIs(

                                str_replace(
                                    '.index',
                                    '.*',
                                    $routeName
                                )

                            ) || (

                                $routeName === 'admin.categories.index'

                                && request()->routeIs(
                                    'admin.collections.*'
                                )

                            );

                        @endphp

                        @if($available)

                            <a
                                href="{{ route($routeName) }}"
                                class="va-nav-link {{ $active ? 'active' : '' }}"
                                data-loader-message="Opening {{ strtolower($label) }}..."
                                @if($active)
                                    aria-current="page"
                                @endif
                            >

                                <i data-lucide="{{ $icon }}"></i>

                                <span>{{ $label }}</span>

                            </a>

                        @else

                            <span
                                class="va-nav-link va-unavailable"
                                aria-disabled="true"
                            >

                                <i data-lucide="{{ $icon }}"></i>

                                <span>{{ $label }}</span>

                            </span>

                        @endif

                    @endforeach

                </div>

            @endforeach

        </nav>


        {{-- SIDEBAR FOOTER --}}

        <div class="va-sidebar-footer">

            <a href="{{ route('home') }}"
               target="_blank"
               rel="noopener noreferrer"
               class="va-nav-link"
               data-no-loader>

                <i data-lucide="external-link"></i>

                <span>View storefront</span>

            </a>

            <form method="POST"
                  action="{{ route('admin.logout') }}"
                  data-loader-message="Signing out securely...">

                @csrf

                <button type="submit"
                        class="va-nav-link">

                    <i data-lucide="log-out"></i>

                    <span>Sign out</span>

                </button>

            </form>

            <small>VICTORY THROUGH BELIEF</small>

        </div>

    </aside>


    {{-- MAIN WORKSPACE --}}

    <div class="va-workspace">

        <header class="va-header">

            <div class="va-header-left">

                <button type="button"
                        class="va-menu-button"
                        id="va-menu-button"
                        aria-label="Toggle navigation"
                        aria-controls="va-sidebar"
                        aria-expanded="false">

                    <i data-lucide="menu"></i>

                </button>

                <div class="va-breadcrumb">

                    <span>Workspace</span>

                    <span>/</span>

                    <strong>

                        @yield('breadcrumb', 'Overview')

                    </strong>

                </div>

            </div>


            {{-- ADMINISTRATOR PROFILE --}}

            <div class="va-header-right">

                <span class="va-header-date">

                    {{ now()->format('D, d M Y') }}

                </span>

                <div class="va-profile">

                    <div class="va-avatar">

                        {{ strtoupper(mb_substr($adminUser->name, 0, 1)) }}

                    </div>

                    <div class="va-profile-text">

                        <strong>

                            {{ $adminUser->name }}

                        </strong>

                        <small>

                            {{ $adminRoleLabel }}

                        </small>

                    </div>

                </div>

            </div>

        </header>


        {{-- PAGE CONTENT --}}

        <main class="va-main">

            @if(session('success'))

                <div class="va-flash va-success"
                     role="status">

                    <i data-lucide="check-circle"></i>

                    {{ session('success') }}

                </div>

            @endif


            @if(session('warning'))

                <div class="va-flash va-warning"
                     role="alert">

                    {{ session('warning') }}

                </div>

            @endif


            @if($errors->any())

                <div class="va-flash va-warning"
                     role="alert">

                    {{ $errors->first() }}

                </div>

            @endif


            @yield('content')


            {{-- WORKSPACE FOOTER --}}

            <footer class="va-footer">

                <span>&copy; {{ date('Y') }} VTB.</span>

                <span>Private management workspace</span>

            </footer>

        </main>

    </div>

</div>


{{-- GLOBAL BRANDED LOADER --}}

<x-admin-loader />


{{-- ADMINISTRATOR SCRIPTS --}}

<script src="{{ asset('js/vendor/lucide.min.js') }}"></script>

<script src="{{ asset('js/admin.js') }}"></script>

@stack('scripts')

</body>

</html>