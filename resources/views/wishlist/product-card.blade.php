<article class="vtb-wl-card"
         data-wishlist-card="{{ $item['id'] }}">

    <div class="vtb-wl-card-media">

        @if($item['url'])

            <a href="{{ $item['url'] }}"
               class="vtb-wl-image-link">

        @else

            <div class="vtb-wl-image-link">

        @endif

            @if($item['image'])

                <img src="{{ $item['image'] }}"
                     alt="{{ $item['image_alt'] }}"
                     loading="lazy"
                     decoding="async">

            @else

                <div class="vtb-wl-placeholder">

                    <strong>V.</strong>

                    <span>VICTORY THROUGH BELIEF</span>

                </div>

            @endif

        @if($item['url'])

            </a>

        @else

            </div>

        @endif


        {{-- Product badge --}}

        @if(!$item['in_stock'])

            <span class="vtb-wl-badge is-unavailable">
                Unavailable
            </span>

        @elseif($item['is_on_sale'])

            <span class="vtb-wl-badge is-sale">

                -{{ $item['discount_percentage'] }}%

            </span>

        @elseif($item['is_new_arrival'])

            <span class="vtb-wl-badge">

                New arrival

            </span>

        @endif


        {{-- Remove saved product --}}

        <button type="button"
                class="vtb-wl-heart saved"
                data-wishlist-product="{{ $item['id'] }}"
                aria-label="Remove product from wishlist"
                aria-pressed="true">

            <svg viewBox="0 0 24 24"
                 fill="none"
                 stroke="currentColor"
                 stroke-width="1.5"
                 aria-hidden="true">

                <path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.7l-1.1-1.1a5.5 5.5 0 0 0-7.8 7.8L12 21l8.8-8.6a5.5 5.5 0 0 0 0-7.8Z"/>

            </svg>

        </button>

    </div>


    <div class="vtb-wl-card-content">

        <span class="vtb-wl-category">

            {{ $item['collection']
                ?: ($item['category'] ?: 'VTB Collection') }}

        </span>


        <h3 class="vtb-wl-product-name">

            @if($item['url'])

                <a href="{{ $item['url'] }}">

                    {{ $item['name'] }}

                </a>

            @else

                {{ $item['name'] }}

            @endif

        </h3>


        {{-- Dynamic pricing --}}

        <div class="vtb-wl-price">

            <strong>

                {{ $item['price_formatted'] }}

            </strong>

            @if($item['original_price_formatted'])

                <del>

                    {{ $item['original_price_formatted'] }}

                </del>

            @endif

        </div>


        {{-- Available colours --}}

        @if(count($item['colors']))

            <div class="vtb-wl-colors">

                @foreach(collect($item['colors'])->take(5) as $color)

                    @php

                        $hex = preg_match(
                            '/^#[a-fA-F0-9]{6}$/',
                            $color['hex'] ?? ''
                        )
                            ? $color['hex']
                            : '#d8d4cc';

                    @endphp

                    <span class="vtb-wl-color
                        {{ !$color['available']
                            ? 'is-unavailable'
                            : '' }}"

                          style="--swatch-color: {{ $hex }}"

                          title="{{ $color['name'] }}"

                          aria-label="{{ $color['name'] }}">

                    </span>

                @endforeach

                @if(count($item['colors']) > 5)

                    <small>

                        +{{ count($item['colors']) - 5 }}

                    </small>

                @endif

            </div>

        @endif


        {{-- Stock availability --}}

        <div class="vtb-wl-stock
             {{ $item['in_stock']
                 ? 'is-available'
                 : 'is-unavailable' }}">

            <span></span>

            {{ $item['stock_label'] }}

        </div>


        {{-- Purchase actions --}}

        <div class="vtb-wl-card-actions">

            @if($item['in_stock'] && $item['url'])

                <a href="{{ $item['url'] }}"
                   class="vtb-wl-primary-button">

                    Select options

                    <span aria-hidden="true">↗</span>

                </a>

            @elseif($item['url'])

                <a href="{{ $item['url'] }}"
                   class="vtb-wl-outline-button">

                    View product

                    <span aria-hidden="true">↗</span>

                </a>

            @else

                <button type="button"
                        class="vtb-wl-outline-button"
                        disabled>

                    Currently unavailable

                </button>

            @endif


            <button type="button"
                    class="vtb-wl-remove"
                    data-wishlist-remove="{{ $item['id'] }}">

                Remove

            </button>

        </div>

    </div>

</article>