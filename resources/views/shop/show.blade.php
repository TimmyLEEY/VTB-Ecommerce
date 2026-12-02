<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="vtb-cart-store" content="{{ route('cart.store') }}">

    <meta name="vtb-cart-url" content="{{ route('cart.index') }}">

    <meta name="description"
        content="{{ $product->meta_description ?? ($product->short_description ?? $product->name) }}">

    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>{{ $product->name }} | VTB</title>

    <link rel="icon" href="{{ asset('images/vtb-logo.png') }}">

    @vite(['resources/css/app.css', 'resources/css/shop.css', 'resources/css/product.css', 'resources/js/app.js', 'resources/js/shop.js', 'resources/js/product.js'])

</head>

<body class="vtb-product-page">

    @php

        $currency = config('store.currency.symbol', '₦');

        // =========================================
        // PRODUCT GALLERY
        // =========================================

        $gallery = $product->images->sortBy('sort_order')->values();

        $initialGallery = $selectedImages->values();

        $initialImage = $initialGallery->first();

        // =========================================
        // PRODUCT COLOURS AND SIZES
        // =========================================

        $colors = $product->variants->unique('color')->values();

        $sizes = $product->variants->pluck('size')->unique()->values();

        // =========================================
        // INITIAL PRODUCT PRICING
        // =========================================

        $availableVariants = $selectedVariants->filter(fn($variant) => $variant->available_stock > 0);

        $pricingVariants = $availableVariants->isNotEmpty() ? $availableVariants : $selectedVariants;

        $initialPrices = $pricingVariants->map(fn($variant) => (float) $variant->current_price);

        $initialMinPrice = $initialPrices->min() ?? (float) $product->current_price;

        $initialMaxPrice = $initialPrices->max() ?? $initialMinPrice;

        $initialSale =
            $product->is_on_sale &&
            $pricingVariants->isNotEmpty() &&
            $pricingVariants->every(fn($variant) => $variant->price === null);

        $initialStock = (int) $selectedVariants->sum(fn($variant) => $variant->available_stock);

        // =========================================
        // JAVASCRIPT VARIANT DATA
        // =========================================

        $variantData = $product->variants
            ->map(
                fn($variant) => [
                    'id' => $variant->id,

                    'color' => $variant->color,

                    'size' => $variant->size,

                    'stock' => (int) $variant->available_stock,

                    'available_stock' => (int) $variant->available_stock,

                    'in_stock' => $variant->available_stock > 0,

                    'max_quantity' => min(
                        (int) config('checkout.maximum_quantity_per_variant', 100),
                        (int) $variant->available_stock,
                    ),

                    'low_stock_threshold' => (int) $variant->low_stock_threshold,

                    'price' => (float) $variant->current_price,

                    'hasPriceOverride' => $variant->price !== null,

                    'sku' => $variant->sku,
                ],
            )
            ->values();

        // =========================================
        // JAVASCRIPT IMAGE DATA
        // =========================================

        $imageData = $gallery
            ->map(
                fn($image) => [
                    'id' => $image->id,

                    'url' => $image->url,

                    'alt' => $image->alt_text ?? $product->name,

                    'color' => $image->color,

                    'sortOrder' => (int) $image->sort_order,
                ],
            )
            ->values();
    @endphp


    <!-- =========================================
         GLOBAL NAVIGATION
    ========================================== -->

    <x-navbar />


    <main class="vtb-pdp-container">

        <!-- =====================================
             BREADCRUMB
        ====================================== -->

        <nav class="vtb-pdp-breadcrumb" aria-label="Breadcrumb">

            <a href="{{ route('home') }}">
                Home
            </a>

            <span>/</span>

            <a href="{{ route('shop.index') }}">
                Shop
            </a>

            <span>/</span>

            <a
                href="{{ route('shop.index', [
                    'category' => $product->category->slug,
                ]) }}">

                {{ $product->category->name }}

            </a>

            <span>/</span>

            <span aria-current="page">
                {{ $product->name }}
            </span>

        </nav>


        <!-- =====================================
             MAIN PRODUCT SECTION
        ====================================== -->

        <section class="vtb-pdp-layout">


            <!-- =================================
                 PRODUCT GALLERY
            ================================== -->

            <div class="vtb-pdp-gallery">


                <!-- DYNAMIC THUMBNAILS -->

                <div class="vtb-pdp-thumbnails" id="vtb-product-thumbnails"
                    @if ($initialGallery->isEmpty()) hidden @endif>

                    @foreach ($initialGallery as $image)
                        <button type="button" class="vtb-pdp-thumbnail {{ $loop->first ? 'is-active' : '' }}"
                            data-image-index="{{ $loop->index }}"
                            aria-label="View product image {{ $loop->iteration }}"
                            aria-pressed="{{ $loop->first ? 'true' : 'false' }}">

                            <img src="{{ $image->url }}" alt="{{ $image->alt_text ?? $product->name }}"
                                loading="lazy" decoding="async">

                        </button>
                    @endforeach

                </div>


                <!-- MAIN PRODUCT IMAGE -->

                <div class="vtb-pdp-main-media" id="vtb-product-media">

                    <img id="vtb-main-image" @if ($initialImage) src="{{ $initialImage->url }}" @endif
                        alt="{{ $initialImage?->alt_text ?? $product->name }}" fetchpriority="high" draggable="false"
                        @if (!$initialImage) hidden @endif>


                    <!-- IMAGE PLACEHOLDER -->

                    <div class="vtb-pdp-placeholder" id="vtb-gallery-placeholder"
                        @if ($initialImage) hidden @endif>

                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor">

                            <path d="m16 3 5 3 2 5-5 2-1-3v11H7V10l-1 3-5-2 2-5 5-3c1 3 7 3 8 0Z" />

                        </svg>

                        <span id="vtb-placeholder-text">

                            {{ $selectedColor ? $selectedColor . ' images coming soon' : 'Image coming soon' }}

                        </span>

                    </div>


                    <!-- DYNAMIC PRODUCT BADGE -->

                    <span class="vtb-pdp-badge" id="vtb-product-badge" @if ($initialStock > 0 && !$initialSale && !$product->is_new_arrival) hidden @endif>

                        @if ($initialStock <= 0)
                            Sold out
                        @elseif ($initialSale)
                            -{{ $product->discount_percentage }}%
                        @elseif ($product->is_new_arrival)
                            New arrival
                        @endif

                    </span>


                    <!-- PREVIOUS IMAGE -->

                    <button type="button" class="vtb-gallery-arrow vtb-gallery-prev" id="vtb-gallery-prev"
                        aria-label="Previous image" @if ($initialGallery->count() < 2) hidden @endif>

                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor">

                            <path d="m15 5-7 7 7 7" />

                        </svg>

                    </button>


                    <!-- NEXT IMAGE -->

                    <button type="button" class="vtb-gallery-arrow vtb-gallery-next" id="vtb-gallery-next"
                        aria-label="Next image" @if ($initialGallery->count() < 2) hidden @endif>

                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor">

                            <path d="m9 5 7 7-7 7" />

                        </svg>

                    </button>


                    <!-- FULLSCREEN GALLERY -->

                    <button type="button" class="vtb-gallery-expand" id="vtb-gallery-expand"
                        aria-label="Expand product image" @if ($initialGallery->isEmpty()) hidden @endif>

                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor">

                            <path d="M8 3H3v5M16 3h5v5M3 16v5h5M21 16v5h-5" />

                        </svg>

                    </button>


                    <!-- DYNAMIC IMAGE COUNTER -->

                    <div class="vtb-gallery-counter" id="vtb-gallery-counter"
                        @if ($initialGallery->isEmpty()) hidden @endif>

                        <span id="vtb-current-image">

                            {{ $initialGallery->isNotEmpty() ? '01' : '00' }}

                        </span>

                        /

                        <span id="vtb-total-images">

                            {{ str_pad($initialGallery->count(), 2, '0', STR_PAD_LEFT) }}

                        </span>

                    </div>

                </div>

            </div>


            <!-- =================================
                 PRODUCT INFORMATION
            ================================== -->

            <div class="vtb-pdp-information">

                <div class="vtb-pdp-eyebrow">

                    {{ $product->collection ?? $product->category->name }}

                </div>


                <h1 class="vtb-pdp-title">

                    {{ $product->name }}

                </h1>


                <!-- =============================
                     DYNAMIC PRODUCT PRICE
                ============================== -->

                <div class="vtb-pdp-price" aria-live="polite">

                    <span id="vtb-product-price">

                        {{ $currency }}{{ number_format($initialMinPrice, 2) }}

                        @if ($initialMaxPrice > $initialMinPrice)
                            – {{ $currency }}{{ number_format($initialMaxPrice, 2) }}
                        @endif

                    </span>

                    <span class="vtb-pdp-old-price" id="vtb-original-price"
                        @if (!$initialSale) hidden @endif>

                        {{ $currency }}{{ number_format($product->price, 2) }}

                    </span>

                </div>


                <!-- REVIEW SUMMARY -->

                <div class="vtb-pdp-review-summary">

                    <a href="#vtb-product-reviews">

                        No reviews yet

                    </a>

                </div>


                <!-- SHORT DESCRIPTION -->

                @if ($product->short_description)
                    <p class="vtb-pdp-short-description">

                        {{ $product->short_description }}

                    </p>
                @endif


                <!-- =============================
                     PRODUCT VARIANTS
                ============================== -->

                <div class="vtb-pdp-variants">


                    <!-- COLOUR SELECTION -->

                    @if ($colors->isNotEmpty())

                        <div class="vtb-pdp-option">

                            <div class="vtb-pdp-option-heading">

                                <span>Colour</span>

                                <span id="vtb-selected-color">

                                    {{ $selectedColor ?? 'Select colour' }}

                                </span>

                            </div>

                            <div class="vtb-pdp-colors" role="group" aria-label="Choose product colour">

                                @foreach ($colors as $color)
                                    @php

                                        $hex = preg_match('/^#[0-9a-fA-F]{6}$/', $color->color_hex ?? '')
                                            ? $color->color_hex
                                            : '#cccccc';

                                        $colorStock = (int) $product->variants
                                            ->where('color', $color->color)
                                            ->sum(fn($variant) => $variant->available_stock);

                                        $isSelected = $selectedColor === $color->color;

                                    @endphp

                                    <button type="button" class="vtb-pdp-color {{ $isSelected ? 'is-selected' : '' }}"
                                        data-color="{{ $color->color }}"
                                        title="{{ $color->color }}{{ $colorStock <= 0 ? ' — Sold out' : '' }}"
                                        aria-label="{{ $color->color }}{{ $colorStock <= 0 ? ' — Sold out' : '' }}"
                                        aria-pressed="{{ $isSelected ? 'true' : 'false' }}">

                                        <span style="background: {{ $hex }}"></span>

                                    </button>
                                @endforeach

                            </div>

                            <div class="vtb-pdp-color-count">

                                {{ $colors->count() }}

                                {{ \Illuminate\Support\Str::plural('colour', $colors->count()) }}

                                · {{ $purchasableColors->count() }} currently available

                            </div>

                        </div>

                    @endif


                    <!-- SIZE SELECTION -->

                    @if ($sizes->isNotEmpty())

                        <div class="vtb-pdp-option">

                            <div class="vtb-pdp-option-heading">

                                <span>Select size</span>

                                <span id="vtb-selected-size">

                                    Choose your size

                                </span>

                            </div>

                            <div class="vtb-pdp-sizes" role="group" aria-label="Choose product size">

                                @foreach ($sizes as $size)
                                    @php

                                        $sizeAvailable = $selectedVariants->contains(
                                            fn($variant) => $variant->size === $size && $variant->available_stock > 0,
                                        );

                                    @endphp

                                    <button type="button" class="vtb-pdp-size" data-size="{{ $size }}"
                                        aria-pressed="false" @disabled(!$sizeAvailable)>

                                        {{ $size }}

                                    </button>
                                @endforeach

                            </div>

                        </div>

                    @endif


                    <!-- STOCK STATUS -->

                    <div class="vtb-pdp-stock {{ $initialStock <= 0 ? 'out-of-stock' : '' }}" id="vtb-stock-status"
                        role="status" aria-live="polite">

                        @if ($initialStock <= 0)
                            This selection is currently out of stock.
                        @else
                            Please select your size.
                        @endif

                    </div>

                </div>


                <!-- =============================
                     QUANTITY AND WISHLIST
                ============================== -->

                <div class="vtb-pdp-purchase-row">

                    <div class="vtb-pdp-quantity">

                        <button type="button" id="vtb-quantity-minus" aria-label="Decrease quantity" disabled>

                            −

                        </button>

                        <input type="number" id="vtb-quantity" value="1" min="1" aria-label="Quantity"
                            readonly>

                        <button type="button" id="vtb-quantity-plus" aria-label="Increase quantity" disabled>

                            +

                        </button>

                    </div>


                    <!-- WISHLIST -->

                    <button type="button" class="vtb-pdp-wishlist" id="vtb-product-wishlist"
                        data-product="{{ $product->id }}" aria-label="Save product to wishlist"
                        aria-pressed="false">

                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor">

                            <path
                                d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.7l-1.1-1.1a5.5 5.5 0 0 0-7.8 7.8L12 21l8.8-8.6a5.5 5.5 0 0 0 0-7.8Z" />

                        </svg>

                        <span>Save</span>

                    </button>

                </div>


                <!-- =============================
                     PURCHASE ACTIONS
                ============================== -->

                <div class="vtb-pdp-actions">

                    <button type="button" class="vtb-pdp-add" id="vtb-add-to-bag" disabled>

                        <span>Add to bag</span>

                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor">

                            <path d="M4 7h16l1 14H3L4 7Z" />

                            <path d="M8 8V6a4 4 0 0 1 8 0v2" />

                        </svg>

                    </button>

                    <button type="button" class="vtb-pdp-buy" id="vtb-buy-now" disabled>

                        Buy now

                    </button>

                </div>


                <!-- PRODUCT REFERENCE -->

                <div class="vtb-pdp-reference">

                    Product reference:

                    <span id="vtb-product-sku">

                        {{ $product->sku }}

                    </span>

                </div>


                <!-- =============================
                     PRODUCT DETAILS ACCORDIONS
                ============================== -->

                <div class="vtb-pdp-accordions">


                    <!-- DESCRIPTION -->

                    <details open>

                        <summary>

                            Product description

                            <span class="vtb-accordion-icon"></span>

                        </summary>

                        <div class="vtb-accordion-content">

                            <p>

                                {{ $product->description ?? 'Further product information will be available soon.' }}

                            </p>

                        </div>

                    </details>


                    <!-- MATERIAL AND CARE -->

                    <details>

                        <summary>

                            Material & Care

                            <span class="vtb-accordion-icon"></span>

                        </summary>

                        <div class="vtb-accordion-content">

                            @if ($product->material)
                                <h4>Material</h4>

                                <p>{{ $product->material }}</p>
                            @endif

                            @if ($product->care_instructions)
                                <h4>Care instructions</h4>

                                <p>{{ $product->care_instructions }}</p>
                            @endif

                            @if (!$product->material && !$product->care_instructions)
                                <p>

                                    Material and care information
                                    will be available soon.

                                </p>
                            @endif

                        </div>

                    </details>


                    <!-- DELIVERY AND RETURNS -->

                    <details>

                        <summary>

                            Delivery & Returns

                            <span class="vtb-accordion-icon"></span>

                        </summary>

                        <div class="vtb-accordion-content">

                            <p>

                                Shipping options and our returns
                                policy will be available soon.

                            </p>

                        </div>

                    </details>

                </div>

            </div>

        </section>


        <!-- =====================================
             BRAND STATEMENT
        ====================================== -->

        <section class="vtb-pdp-brand-statement">

            <span>More than clothing.</span>

            <h2>

                Wear what you <em>believe.</em>

            </h2>

            <p>

                Victory Through Belief. Built Different.

            </p>

        </section>


        <!-- =====================================
             CUSTOMER REVIEWS
        ====================================== -->

        <section class="vtb-pdp-reviews" id="vtb-product-reviews">

            <div class="vtb-pdp-section-heading">

                <div>

                    <span class="vtb-pdp-eyebrow">

                        The VTB Community

                    </span>

                    <h2>Customer reviews.</h2>

                </div>

                <span class="vtb-pdp-review-count">

                    0 reviews

                </span>

            </div>

            <div class="vtb-pdp-review-empty">

                <div class="vtb-pdp-stars" aria-label="Not yet rated">

                    ☆ ☆ ☆ ☆ ☆

                </div>

                <h3>Every story starts somewhere.</h3>

                <p>

                    There are no customer reviews for this
                    product yet.

                </p>

            </div>

        </section>


        <!-- =====================================
             SMART PRODUCT RECOMMENDATIONS
        ====================================== -->

        @if ($relatedProducts->isNotEmpty())

            <section class="vtb-pdp-related" id="vtb-recommended-products">

                <div class="vtb-pdp-section-heading">

                    <div>

                        <span class="vtb-pdp-eyebrow">

                            Discover more

                        </span>

                        <h2>You may also like.</h2>

                        <p class="vtb-pdp-related-description">

                            More pieces. More ways to express
                            what you believe.

                        </p>

                    </div>

                    <a href="{{ route('shop.index') }}" class="vtb-pdp-view-all">

                        View all products ↗

                    </a>

                </div>


                <!-- REUSABLE PRODUCT CARDS -->

                <div class="vtb-pdp-recommendations vtb-shop">

                    <div class="product-grid">

                        @foreach ($relatedProducts as $related)
                            <x-product-card :product="$related" :index="$loop->index" />
                        @endforeach

                    </div>

                </div>

            </section>

        @endif

    </main>


    <!-- =========================================
         FULLSCREEN PRODUCT GALLERY
    ========================================== -->

    <dialog class="vtb-pdp-lightbox" id="vtb-product-lightbox" aria-label="Enlarged product gallery">

        <div class="vtb-lightbox-header">

            <div class="vtb-lightbox-title">

                <span>{{ $product->name }}</span>

                <small id="vtb-lightbox-color">

                    {{ $selectedColor }}

                </small>

            </div>

            <button type="button" id="vtb-lightbox-close" aria-label="Close gallery">

                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor">

                    <path d="m6 6 12 12M18 6 6 18" />

                </svg>

            </button>

        </div>


        <div class="vtb-lightbox-content">

            <button type="button" id="vtb-lightbox-prev" aria-label="Previous image"
                @if ($initialGallery->count() < 2) hidden @endif>

                ‹

            </button>

            <img id="vtb-lightbox-image" alt="{{ $product->name }}" draggable="false">

            <button type="button" id="vtb-lightbox-next" aria-label="Next image"
                @if ($initialGallery->count() < 2) hidden @endif>

                ›

            </button>

        </div>


        <div class="vtb-lightbox-footer">

            <span id="vtb-lightbox-counter"></span>

        </div>

    </dialog>


    <!-- =========================================
         PRODUCT NOTIFICATIONS
    ========================================== -->

    <div class="vtb-pdp-toast" id="vtb-product-toast" role="status" aria-live="polite"></div>


    <!-- =========================================
         GLOBAL FOOTER
    ========================================== -->

    <x-footer />


   <!-- =========================================
     SERVER-SIDE PRODUCT DATA
========================================== -->

<script>

    window.VTBProduct = {{ Illuminate\Support\Js::from([

        'id' => $product->id,

        'name' => $product->name,

        'sku' => $product->sku,

        'url' => route('shop.show', $product),

        'currency' => $currency,

        'currencyCode' => config(
            'store.currency.code',
            'NGN'
        ),

        'basePrice' => (float) $product->current_price,

        'originalPrice' => (float) $product->price,

        'isOnSale' => (bool) $product->is_on_sale,

        'discountPercentage' =>
            $product->discount_percentage,

        'isNewArrival' =>
            (bool) $product->is_new_arrival,

        'selectedColor' => $selectedColor,

        'variants' => $variantData,

        'images' => $imageData,

        'maximumQuantity' => (int) config(
            'checkout.maximum_quantity_per_variant',
            100
        ),

        'colorAvailability' => $colorAvailability,

        'purchasableColors' => $purchasableColors,

        'selectedColorAvailableStock' =>
            $selectedColorAvailableStock,

        'selectedColorInStock' =>
            $selectedColorInStock,

    ]) }};

</script>

</body>

</html>
