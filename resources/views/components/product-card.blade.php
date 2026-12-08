@props(['product', 'index' => 0])

@php

    $currency = config('store.currency.symbol', '₦');

    // =========================================
    // ACTIVE PRODUCT VARIANTS
    // =========================================

    $activeVariants = $product->variants->filter(fn($variant) => $variant->is_active);

    $productColors = $activeVariants->groupBy('color');

    // =========================================
    // PURCHASABLE COLOURS
    // =========================================

    $purchasableColors = $productColors->filter(function ($variants) {
        return $variants->contains(fn($variant) => $variant->available_stock > 0);
    });

    // =========================================
    // PRIMARY PRODUCT IMAGE
    // =========================================

    $primaryImage = $product->primaryImage ?? $product->images->first();

    // =========================================
    // REQUESTED PRODUCT COLOUR
    // =========================================

    $requestedColor = request('color');

    $defaultColor = null;

    if (is_string($requestedColor)) {
        $defaultColor = $productColors->keys()->first(fn($color) => strcasecmp($color, $requestedColor) === 0);
    }

    // =========================================
    // INTELLIGENT DEFAULT COLOUR
    // =========================================

    if ($defaultColor === null) {
        $primaryColor = $primaryImage?->color;

        if ($primaryColor && $purchasableColors->has($primaryColor)) {
            $defaultColor = $primaryColor;
        } else {
            $defaultColor =
                $purchasableColors->keys()->first() ??
                ($productColors->has($primaryColor ?? '') ? $primaryColor : $productColors->keys()->first());
        }
    }

    // =========================================
    // COLOUR INVENTORY AND PRICING
    // =========================================

  $colorData = $productColors->map(function ($variants, $color) use ($product) {

    // Retrieve colour-specific product photographs.

    $colorImages = $product->images
        ->filter(function ($image) use ($color) {
            return filled($image->color)
                && strcasecmp(trim($image->color), trim($color)) === 0;
        })
        ->sortBy('sort_order')
        ->values();

    // Retrieve general product photographs.

    $generalImages = $product->images
        ->filter(fn($image) => blank($image->color))
        ->sortBy('sort_order')
        ->values();

    // Prioritize colour-specific images.
    // Use general images when no matching images exist.

    $images = $colorImages->isNotEmpty()
        ? $colorImages
        : $generalImages;

        // Only include purchasable variants
        // when calculating available prices.

        $availableVariants = $variants->filter(fn($variant) => $variant->available_stock > 0);

        // Preserve pricing for sold-out colours.

        $priceVariants = $availableVariants->isNotEmpty() ? $availableVariants : $variants;

        $prices = $priceVariants->map(fn($variant) => (float) ($variant->price ?? $product->current_price));

        // Validate the colour swatch.

        $hex = $variants->first()->color_hex;

        // Reservation-aware colour inventory.

        $availableStock = (int) $variants->sum(fn($variant) => $variant->available_stock);

        return [
            'name' => $color,

            'hex' => preg_match('/^#[0-9a-fA-F]{6}$/', $hex ?? '') ? $hex : '#cccccc',

            // Preserve compatibility with shop.js.

            'stock' => $availableStock,

            'available_stock' => $availableStock,

            'in_stock' => $availableStock > 0,

            // Dynamic product pricing.

            'minPrice' => (float) $prices->min(),

            'maxPrice' => (float) $prices->max(),

            'onSale' => $product->is_on_sale && $priceVariants->every(fn($variant) => $variant->price === null),

            // Reservation-aware size inventory.

            'sizes' => $variants
                ->groupBy('size')
                ->map(function ($items, $size) {
                    $sizeStock = (int) $items->sum(fn($variant) => $variant->available_stock);

                    return [
                        'name' => $size,

                        'stock' => $sizeStock,

                        'available_stock' => $sizeStock,

                        'in_stock' => $sizeStock > 0,
                    ];
                })
                ->values(),

            // Product photographs.

            'images' => $images
                ->map(
                    fn($image) => [
                        'url' => $image->url,

                        'alt' => $image->alt_text ?? $product->name,
                    ],
                )
                ->values(),
        ];
    });

    // =========================================
    // INITIAL PRODUCT CARD STATE
    // =========================================

    $initial = $colorData->get($defaultColor);

    $frontImage = $initial['images'][0] ?? null;

    $backImage = $initial['images'][1] ?? null;

    // Fallback for products without colour variants.

    if ($colorData->isEmpty() && $primaryImage) {
        $frontImage = [
            'url' => $primaryImage->url,

            'alt' => $primaryImage->alt_text ?? $product->name,
        ];
    }

    // =========================================
    // INITIAL PRODUCT PRICE
    // =========================================

    $initialPrice = $initial['minPrice'] ?? (float) $product->current_price;

    $initialMaxPrice = $initial['maxPrice'] ?? $initialPrice;

    // =========================================
    // INITIAL PRODUCT AVAILABILITY
    // =========================================

    $initialStock = (int) ($initial['available_stock'] ?? 0);

    $initialSale = $initial['onSale'] ?? false;

    $totalAvailableStock = (int) $activeVariants->sum(fn($variant) => $variant->available_stock);

    $productInStock = $totalAvailableStock > 0;

    // =========================================
    // PRODUCT URLS
    // =========================================

    $productUrl = route('shop.show', $product);

    $selectedUrl = $defaultColor
        ? route('shop.show', [
            'product' => $product->slug,

            'color' => $defaultColor,
        ])
        : $productUrl;

    // =========================================
    // JAVASCRIPT PRODUCT CARD DATA
    // =========================================

    $cardData = [
        'id' => $product->id,

        'name' => $product->name,

        'url' => $productUrl,

        'currency' => $currency,

        'originalPrice' => (float) $product->price,

        'discountPercentage' => $product->discount_percentage,

        'isNewArrival' => (bool) $product->is_new_arrival,

        'defaultColor' => $defaultColor,

        'available_stock' => $totalAvailableStock,

        'in_stock' => $productInStock,

        'availableColorCount' => $purchasableColors->count(),

        'colors' => $colorData->values(),
    ];
@endphp

<article class="product-card" data-product-card style="animation-delay: {{ min($index, 8) * 70 }}ms">

    <!-- PRODUCT DATA -->

    <script type="application/json" class="product-card-data">
        {!! json_encode(
            $cardData,
            JSON_HEX_TAG |
            JSON_HEX_AMP |
            JSON_HEX_APOS |
            JSON_HEX_QUOT |
            JSON_THROW_ON_ERROR
        ) !!}
    </script>


    <!-- =====================================
         PRODUCT MEDIA
    ====================================== -->

    <div class="product-media {{ $backImage ? 'has-back' : '' }}">

        <a href="{{ $selectedUrl }}" data-product-link aria-label="View {{ $product->name }}">

            <img class="product-image front-image"
                @if ($frontImage) src="{{ $frontImage['url'] }}" @endif
                alt="{{ $frontImage['alt'] ?? $product->name }}" loading="{{ $index < 4 ? 'eager' : 'lazy' }}"
                decoding="async" @if (!$frontImage) hidden @endif>

            <img class="product-image back-image" @if ($backImage) src="{{ $backImage['url'] }}" @endif
                alt="{{ $backImage['alt'] ?? $product->name }}" loading="lazy" decoding="async"
                @if (!$backImage) hidden @endif>


            <!-- IMAGE PLACEHOLDER -->

            <div class="product-placeholder" @if ($frontImage) hidden @endif>

                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor">
                    <path d="m16 3 5 3 2 5-5 2-1-3v11H7V10l-1 3-5-2 2-5 5-3c1 3 7 3 8 0Z" />
                </svg>

                <span>Image coming soon</span>

            </div>

        </a>


        <!-- PRODUCT BADGES -->

        <div class="product-badges">

            <span class="product-badge {{ $initialStock > 0 && $initialSale ? 'sale' : '' }}" data-product-badge
                @if ($initialStock > 0 && !$initialSale && !$product->is_new_arrival) hidden @endif>

                @if ($initialStock <= 0)
                    Sold out
                @elseif ($initialSale)
                    -{{ $product->discount_percentage }}%
                @elseif ($product->is_new_arrival)
                    New arrival
                @endif

            </span>

        </div>


        <!-- WISHLIST -->

        <button type="button" class="wishlist-button" data-product="{{ $product->id }}"
            aria-label="Save {{ $product->name }}" aria-pressed="false">

            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor">

                <path
                    d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.7l-1.1-1.1a5.5 5.5 0 0 0-7.8 7.8L12 21l8.8-8.6a5.5 5.5 0 0 0 0-7.8Z" />

            </svg>

        </button>


        <!-- VIEW PRODUCT -->

        <a href="{{ $selectedUrl }}" class="product-quick-link" data-product-link>

            View product

            <span>↗</span>

        </a>

    </div>


    <!-- =====================================
         PRODUCT INFORMATION
    ====================================== -->

    <div class="product-info">

        <p class="product-collection">

            {{ $product->collection ?? $product->category->name }}

        </p>


        <a href="{{ $selectedUrl }}" class="product-title" data-product-link>

            {{ $product->name }}

        </a>


        <!-- PRODUCT PRICE -->

        <div class="product-price">

            <span data-current-price>

                {{ $currency }}{{ number_format($initialPrice, 2) }}

                @if ($initialMaxPrice > $initialPrice)
                    – {{ $currency }}{{ number_format($initialMaxPrice, 2) }}
                @endif

            </span>

            <span class="old-price" data-original-price @if (!$initialSale) hidden @endif>

                {{ $currency }}{{ number_format($product->price, 2) }}

            </span>

        </div>


        <!-- =====================================
             INTERACTIVE PRODUCT COLOURS
        ====================================== -->

        @if ($colorData->isNotEmpty())

            <div class="product-color-heading">

                <span>
                    Colour:
                    <strong data-selected-color>
                        {{ $defaultColor }}
                    </strong>
                </span>

                <span class="product-color-count">

                    {{ $colorData->count() }}

                    {{ \Illuminate\Support\Str::plural('colour', $colorData->count()) }}

                    · {{ $purchasableColors->count() }} available

                </span>

            </div>

            <div class="product-colors" role="group" aria-label="Available colours">

                @foreach ($colorData as $color)
                    <button type="button"
                        class="color-dot product-color-button {{ $defaultColor === $color['name'] ? 'is-selected' : '' }}"
                        data-color="{{ $color['name'] }}"
                        title="{{ $color['name'] }}{{ $color['stock'] <= 0 ? ' — Sold out' : '' }}"
                        aria-label="{{ $color['name'] }}{{ $color['stock'] <= 0 ? ' — Sold out' : '' }}"
                        aria-pressed="{{ $defaultColor === $color['name'] ? 'true' : 'false' }}"
                        style="--swatch-color: {{ $color['hex'] }}">

                        <span></span>

                    </button>
                @endforeach

            </div>

        @endif


        <!-- PRODUCT SIZES -->

        <div class="product-sizes" data-product-sizes>

            @foreach ($initial['sizes'] ?? [] as $size)
                <span class="size-chip {{ $size['stock'] <= 0 ? 'unavailable' : '' }}">

                    {{ $size['name'] }}

                </span>
            @endforeach

        </div>


        <!-- STOCK STATUS -->

        <div class="product-card-stock {{ $initialStock <= 0 ? 'is-unavailable' : 'is-available' }}" data-card-stock
            role="status" aria-live="polite">

            {{ $initialStock > 0 ? 'In stock' : 'Sold out' }}

        </div>


        <!-- PRODUCT REVIEWS -->

        <div class="review-status">

            No reviews yet

        </div>

    </div>

</article>
