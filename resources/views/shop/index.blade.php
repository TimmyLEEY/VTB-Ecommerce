
<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <meta name="description"
          content="Explore the VTB Signature Collection. Victory Through Belief.">

    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>Shop the Collection | VTB</title>

    <link rel="icon"
          type="image/png"
          href="{{ asset('images/vtb-logo.png') }}">

    @vite([
        'resources/css/app.css',
        'resources/css/shop.css',
        'resources/js/app.js',
        'resources/js/shop.js'
    ])

</head>

<body class="vtb-shop">

    @php
        $currency = config('store.currency.symbol', '₦');
    @endphp


    <!-- ======================================
         GLOBAL NAVIGATION
    ======================================= -->

    <x-navbar />


    <!-- ======================================
         COLLECTION HERO
    ======================================= -->

    <section class="shop-hero">

        <div class="hero-watermark" aria-hidden="true">
            VTB
        </div>

        <div class="hero-inner">

            <div class="eyebrow">
                The Signature Collection
            </div>

            <h1>
                Wear your<br>
                <em>belief.</em>
            </h1>

            <p>
                More than what you wear. A reflection of
                who you are, what you believe, and everything
                you're becoming.
            </p>

        </div>

    </section>


    <!-- ======================================
         PRODUCT CATALOGUE
    ======================================= -->

    <main class="shop-container" id="catalogue">


        <!-- BREADCRUMB -->

        <div class="breadcrumb">

            <a href="{{ route('home') }}">Home</a>

            <span>/</span>

            <span aria-current="page">Shop</span>

        </div>


        <!-- CATALOGUE HEADING -->

        <div class="catalogue-heading">

            <div>

                <h2>Explore the collection.</h2>

                <p>

                    {{ $products->total() }}

                    {{ \Illuminate\Support\Str::plural(
                        'product',
                        $products->total()
                    ) }}

                </p>

            </div>

            <div class="eyebrow">
                VTB / 01
            </div>

        </div>


        <!-- ======================================
             CATALOGUE TOOLBAR
        ======================================= -->

        <div class="catalogue-toolbar">


            <!-- FILTER BUTTON -->

            <button
                type="button"
                class="filter-button"
                id="openFilters"
                aria-controls="filterDrawer"
                aria-expanded="false"
            >

                <svg
                    width="16"
                    height="16"
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    stroke-width="1.5"
                >

                    <path d="M4 7h16M4 17h16"/>

                    <circle
                        cx="9"
                        cy="7"
                        r="2"
                        fill="currentColor"
                    />

                    <circle
                        cx="15"
                        cy="17"
                        r="2"
                        fill="currentColor"
                    />

                </svg>

                Filter products

            </button>


            <div class="toolbar-right">


                <!-- PRODUCT SEARCH -->

                <form
                    method="GET"
                    action="{{ route('shop.index') }}"
                    class="search-form"
                    id="searchForm"
                >

                    @foreach (
                        request()->except(['search', 'page'])
                        as $key => $value
                    )

                        @if (is_scalar($value))

                            <input
                                type="hidden"
                                name="{{ $key }}"
                                value="{{ $value }}"
                            >

                        @endif

                    @endforeach

                    <button
                        type="submit"
                        class="icon-button"
                        aria-label="Submit search"
                    >

                        <svg
                            viewBox="0 0 24 24"
                            fill="none"
                            stroke="currentColor"
                        >

                            <circle cx="11" cy="11" r="7"/>

                            <path d="m20 20-4-4"/>

                        </svg>

                    </button>

                    <input
                        type="search"
                        name="search"
                        id="searchInput"
                        placeholder="Find your next favourite..."
                        value="{{ request('search') }}"
                        aria-label="Search products"
                    >

                </form>


                <!-- PRODUCT SORTING -->

                <form
                    method="GET"
                    action="{{ route('shop.index') }}"
                    class="sort-form"
                >

                    @foreach (
                        request()->except(['sort', 'page'])
                        as $key => $value
                    )

                        @if (is_scalar($value))

                            <input
                                type="hidden"
                                name="{{ $key }}"
                                value="{{ $value }}"
                            >

                        @endif

                    @endforeach

                    <select
                        name="sort"
                        aria-label="Sort products"
                        onchange="this.form.submit()"
                    >

                        <option
                            value="latest"
                            @selected(request('sort', 'latest') === 'latest')
                        >
                            Latest arrivals
                        </option>

                        <option
                            value="featured"
                            @selected(request('sort') === 'featured')
                        >
                            Featured
                        </option>

                        <option
                            value="price_low"
                            @selected(request('sort') === 'price_low')
                        >
                            Price: Low to high
                        </option>

                        <option
                            value="price_high"
                            @selected(request('sort') === 'price_high')
                        >
                            Price: High to low
                        </option>

                        <option
                            value="name"
                            @selected(request('sort') === 'name')
                        >
                            Name: A–Z
                        </option>

                    </select>

                </form>

            </div>

        </div>


        <!-- ======================================
             DYNAMIC CATEGORY TABS
        ======================================= -->

        <div class="category-tabs">

            <a
                href="{{ route(
                    'shop.index',
                    request()->except(['category', 'page'])
                ) }}"

                class="category-tab {{ !request('category') ? 'active' : '' }}"
            >

                All products

            </a>

            @foreach ($categories as $category)

                @if ($category->products_count > 0)

                    <a
                        href="{{ route(
                            'shop.index',
                            array_merge(
                                request()->except('page'),
                                ['category' => $category->slug]
                            )
                        ) }}"

                        class="category-tab {{ request('category') === $category->slug ? 'active' : '' }}"
                    >

                        {{ $category->name }}

                        ({{ $category->products_count }})

                    </a>

                @endif

            @endforeach

        </div>


        <!-- ======================================
             DYNAMIC PRODUCT GRID
        ======================================= -->

        @if ($products->count())

            <div class="product-grid">

                @foreach ($products as $product)

                    <x-product-card
                        :product="$product"
                        :index="$loop->index"
                    />

                @endforeach

            </div>

        @else


            <!-- EMPTY PRODUCT STATE -->

            <div class="empty-state">

                <h3>No products found.</h3>

                <p>
                    Try changing your search or clearing
                    the selected filters.
                </p>

                <a
                    href="{{ route('shop.index') }}"
                    class="dark-button"
                >

                    Explore all products

                </a>

            </div>

        @endif


        <!-- PRODUCT PAGINATION -->

        <div class="pagination-container">

            {{ $products->links() }}

        </div>

    </main>


    <!-- ======================================
         FILTER DRAWER OVERLAY
    ======================================= -->

    <div
        class="drawer-overlay"
        id="drawerOverlay"
        aria-hidden="true"
    ></div>


    <!-- ======================================
         FILTER DRAWER
    ======================================= -->

    <aside
        class="filter-drawer"
        id="filterDrawer"
        role="dialog"
        aria-modal="true"
        aria-label="Product filters"
        inert
    >

        <div class="drawer-header">

            <h3>Filter products</h3>

            <button
                type="button"
                class="icon-button"
                id="closeFilters"
                aria-label="Close filters"
            >

                <svg
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                >

                    <path d="m6 6 12 12M18 6 6 18"/>

                </svg>

            </button>

        </div>


        <!-- FILTER FORM -->

        <form
            method="GET"
            action="{{ route('shop.index') }}"
            class="drawer-form"
        >

            @if (request()->filled('search'))

                <input
                    type="hidden"
                    name="search"
                    value="{{ request('search') }}"
                >

            @endif

            @if (request()->filled('sort'))

                <input
                    type="hidden"
                    name="sort"
                    value="{{ request('sort') }}"
                >

            @endif


            <div class="drawer-content">


                <!-- ==================================
                     CATEGORY FILTER
                =================================== -->

                <section class="filter-section">

                    <h4>Category</h4>

                    <label class="filter-option">

                        <input
                            type="radio"
                            name="category"
                            value=""
                            @checked(!request('category'))
                        >

                        All categories

                    </label>

                    @foreach ($categories as $category)

                        <label class="filter-option">

                            <input
                                type="radio"
                                name="category"
                                value="{{ $category->slug }}"
                                @checked(request('category') === $category->slug)
                            >

                            {{ $category->name }}

                            <small>

                                {{ $category->products_count }}

                            </small>

                        </label>

                    @endforeach

                </section>


                <!-- ==================================
                     DYNAMIC COLOUR FILTER
                =================================== -->

                <section class="filter-section">

                    <h4>Colour</h4>

                    <label class="filter-option">

                        <input
                            type="radio"
                            name="color"
                            value=""
                            @checked(!request('color'))
                        >

                        All colours

                    </label>

                    @foreach ($colors as $color)

                        <label class="filter-option">

                            <input
                                type="radio"
                                name="color"
                                value="{{ $color->color }}"
                                @checked(request('color') === $color->color)
                            >

                            {{ $color->color }}

                        </label>

                    @endforeach

                </section>


                <!-- ==================================
                     DYNAMIC SIZE FILTER
                =================================== -->

                <section class="filter-section">

                    <h4>Size</h4>

                    <label class="filter-option">

                        <input
                            type="radio"
                            name="size"
                            value=""
                            @checked(!request('size'))
                        >

                        All sizes

                    </label>

                    @foreach ($sizes as $size)

                        <label class="filter-option">

                            <input
                                type="radio"
                                name="size"
                                value="{{ $size }}"
                                @checked(request('size') === $size)
                            >

                            {{ $size }}

                        </label>

                    @endforeach

                </section>


                <!-- ==================================
                     PRICE FILTER
                =================================== -->

                <section class="filter-section">

                    <h4>

                        Price range
                        ({{ config('store.currency.code', 'NGN') }})

                    </h4>

                    <div class="price-inputs">

                        <input
                            type="number"
                            name="min_price"
                            min="0"
                            step="0.01"
                            placeholder="Min price"
                            aria-label="Minimum price"
                            value="{{ request('min_price') }}"
                        >

                        <input
                            type="number"
                            name="max_price"
                            min="0"
                            step="0.01"
                            placeholder="Max price"
                            aria-label="Maximum price"
                            value="{{ request('max_price') }}"
                        >

                    </div>

                </section>

            </div>


            <!-- ==================================
                 FILTER ACTIONS
            =================================== -->

            <div class="drawer-footer">

                <button
                    type="submit"
                    class="dark-button"
                >

                    Apply filters

                </button>

                <a
                    href="{{ route('shop.index') }}"
                    class="clear-filters"
                >

                    Clear all filters

                </a>

            </div>

        </form>

    </aside>


    <!-- ======================================
         GLOBAL FOOTER
    ======================================= -->

    <x-footer />


    <!-- ======================================
         PAGE-SPECIFIC INTERACTIONS

         Product colours, mobile image swipe,
         wishlist and notifications are handled
         separately in resources/js/shop.js.
    ======================================= -->

    <script>

        document.addEventListener('DOMContentLoaded', () => {


            /* ======================================
               FILTER DRAWER ELEMENTS
            ====================================== */

            const drawer =
                document.getElementById('filterDrawer');

            const overlay =
                document.getElementById('drawerOverlay');

            const openButton =
                document.getElementById('openFilters');

            const closeButton =
                document.getElementById('closeFilters');


            /* ======================================
               OPEN FILTER DRAWER
            ====================================== */

            function openDrawer() {

                if (!drawer || !overlay || !openButton) return;

                drawer.inert = false;

                drawer.classList.add('visible');

                overlay.classList.add('visible');

                document.body.classList.add('drawer-open');

                openButton.setAttribute(
                    'aria-expanded',
                    'true'
                );

                closeButton?.focus();

            }


            /* ======================================
               CLOSE FILTER DRAWER
            ====================================== */

            function closeDrawer() {

                if (!drawer || !overlay || !openButton) return;

                openButton.focus();

                drawer.classList.remove('visible');

                overlay.classList.remove('visible');

                document.body.classList.remove('drawer-open');

                openButton.setAttribute(
                    'aria-expanded',
                    'false'
                );

                drawer.inert = true;

            }


            openButton?.addEventListener(
                'click',
                openDrawer
            );

            closeButton?.addEventListener(
                'click',
                closeDrawer
            );

            overlay?.addEventListener(
                'click',
                closeDrawer
            );


            /* ======================================
               FILTER DRAWER KEYBOARD SUPPORT
            ====================================== */

            document.addEventListener('keydown', event => {

                if (
                    !drawer ||
                    !drawer.classList.contains('visible')
                ) return;


                // Close drawer using Escape.

                if (event.key === 'Escape') {

                    event.preventDefault();

                    closeDrawer();

                    return;

                }


                // Keep keyboard navigation inside
                // the open filter drawer.

                if (event.key === 'Tab') {

                    const elements = Array.from(

                        drawer.querySelectorAll(

                            'button, input:not([type="hidden"]), a[href], select'

                        )

                    ).filter(element => {

                        return !element.disabled &&

                            element.tabIndex >= 0 &&

                            element.getClientRects().length > 0;

                    });

                    const first = elements[0];

                    const last = elements[elements.length - 1];

                    if (!first || !last) {

                        event.preventDefault();

                        return;

                    }

                    if (
                        !drawer.contains(document.activeElement)
                    ) {

                        event.preventDefault();

                        if (event.shiftKey) {

                            last.focus();

                        } else {

                            first.focus();

                        }

                        return;

                    }

                    if (
                        event.shiftKey &&
                        document.activeElement === first
                    ) {

                        event.preventDefault();

                        last.focus();

                    } else if (
                        !event.shiftKey &&
                        document.activeElement === last
                    ) {

                        event.preventDefault();

                        first.focus();

                    }

                }

            });


            /* ======================================
               GLOBAL NAVBAR SEARCH
            ====================================== */

            const searchInput =
                document.getElementById('searchInput');


            function focusProductSearch() {

                if (
                    window.location.hash === '#catalogue' &&
                    searchInput
                ) {

                    searchInput.focus({

                        preventScroll: true

                    });

                }

            }


            window.addEventListener(

                'hashchange',

                focusProductSearch

            );


            focusProductSearch();

        });

    </script>

</body>

</html>
