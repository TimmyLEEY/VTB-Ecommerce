<section class="vtb-wishlist"
         id="vtb-wishlist-page"
         data-mode="{{ $mode }}">

    {{-- Editorial hero --}}

    <div class="vtb-wl-hero">

        <div class="vtb-wl-hero-decoration"
             aria-hidden="true">

            V.

        </div>

        <div class="vtb-wl-hero-content">

            <span class="vtb-wl-eyebrow">

                THE VTB PERSONAL COLLECTION

            </span>

            <h1>

                Pieces worth <em>keeping.</em>

            </h1>

            <p>

                A collection of everything that speaks to you.
                Your style, saved for another moment.

            </p>

            <div class="vtb-wl-hero-count">

                <span data-wishlist-count>

                    {{ $initialCount ?? 0 }}

                </span>

                SAVED PIECES

            </div>

        </div>

    </div>


    {{-- Guest membership invitation --}}

    @if($mode === 'guest')

        <div class="vtb-wl-membership">

            <div>

                <span class="vtb-wl-eyebrow">

                    MAKE IT PERSONAL

                </span>

                <h2>

                    Your favourites. Everywhere.

                </h2>

                <p>

                    Save your collection to your VTB account
                    and access it across your devices.

                </p>

            </div>

            @auth

                @if(!auth()->user()->hasVerifiedEmail())

                    <a href="{{ route('verification.notice') }}"
                       class="vtb-wl-primary-button">

                        Verify your email ↗

                    </a>

                @endif

            @else

                <a href="{{ route('login') }}"
                   class="vtb-wl-primary-button">

                    Sign in to VTB ↗

                </a>

            @endauth

        </div>

    @endif


    {{-- Wishlist toolbar --}}

    <div class="vtb-wl-toolbar">

        <div>

            <span class="vtb-wl-eyebrow">

                CURATED BY YOU

            </span>

            <h2>Your selection.</h2>

        </div>

        <button type="button"
                class="vtb-wl-clear-button"
                data-wishlist-clear
                disabled>

            Clear wishlist

        </button>

    </div>


    {{-- Loading state --}}

    <div class="vtb-wl-loading"
         id="vtb-wl-loading"
         role="status"
         @if($mode !== 'guest') hidden @endif>

        <span class="vtb-wl-spinner"></span>

        <p>Preparing your collection...</p>

        <div class="vtb-wl-skeleton-grid"
             aria-hidden="true">

            @for($i = 0; $i < 3; $i++)

                <div class="vtb-wl-skeleton">

                    <div></div>

                    <span></span>

                    <span></span>

                </div>

            @endfor

        </div>

    </div>


    {{-- Request error --}}

    <div class="vtb-wl-error"
         id="vtb-wl-error"
         role="alert"
         hidden>

        <h3>

            Something interrupted your collection.

        </h3>

        <p>

            We couldn't retrieve your saved products.
            Your wishlist has not been cleared.

        </p>

        <button type="button"
                class="vtb-wl-outline-button"
                data-wishlist-retry>

            Try again

        </button>

    </div>


    {{-- Product grid --}}

    <div class="vtb-wl-grid"
         id="vtb-wl-grid">

        @if($mode === 'member')

            @foreach($items ?? [] as $item)

                @include('wishlist.product-card', [
                    'item' => $item,
                ])

            @endforeach

        @endif

    </div>


    {{-- Pagination --}}

    @if($mode === 'member' && isset($wishlists))

        <div class="vtb-wl-pagination"
             id="vtb-wl-pagination">

            {{ $wishlists->links() }}

        </div>

    @endif


    {{-- Empty wishlist --}}

    <div class="vtb-wl-empty"
         id="vtb-wl-empty"
         hidden>

        <div class="vtb-wl-empty-icon">

            <svg viewBox="0 0 24 24"
                 fill="none"
                 stroke="currentColor"
                 stroke-width=".8"
                 aria-hidden="true">

                <path d="M20.8 4.6a5.5 5.5 0 0 0-7.8 0L12 5.7l-1.1-1.1a5.5 5.5 0 0 0-7.8 7.8L12 21l8.8-8.6a5.5 5.5 0 0 0 0-7.8Z"/>

            </svg>

        </div>

        <span class="vtb-wl-eyebrow">

            A NEW BEGINNING

        </span>

        <h2>

            Room for something <em>extraordinary.</em>

        </h2>

        <p>

            Your wishlist is waiting for the pieces
            that define your personal style.

            Explore our collection and save what
            speaks to you.

        </p>

        <a href="{{ route('shop.index') }}"
           class="vtb-wl-primary-button">

            Discover the collection ↗

        </a>

    </div>


    {{-- Clear wishlist confirmation --}}

    <dialog id="vtb-wl-clear-dialog"
            class="vtb-wl-dialog"
            aria-labelledby="vtb-wl-dialog-title">

        <div class="vtb-wl-dialog-inner">

            <button type="button"
                    class="vtb-wl-dialog-close"
                    data-wishlist-dialog-close
                    aria-label="Close confirmation">

                &times;

            </button>

            <span class="vtb-wl-eyebrow">

                YOUR COLLECTION

            </span>

            <h2 id="vtb-wl-dialog-title">

                A fresh start?

            </h2>

            <p>

                Are you sure you want to remove every
                product from your wishlist?

                This will not remove anything from
                your shopping bag.

            </p>

            <div class="vtb-wl-dialog-actions">

                <button type="button"
                        class="vtb-wl-outline-button"
                        data-wishlist-dialog-close
                        autofocus>

                    Keep my wishlist

                </button>

                <button type="button"
                        class="vtb-wl-danger-button"
                        data-wishlist-confirm-clear>

                    Clear wishlist

                </button>

            </div>

        </div>

    </dialog>


    {{-- Brand signature --}}

    <div class="vtb-wl-signature">

        <strong>V.</strong>

        <h3>Your style. Your statement.</h3>

        <span>VICTORY THROUGH BELIEF</span>

    </div>

    <noscript>

        <p>

            Please enable JavaScript to manage
            your saved products.

        </p>

    </noscript>

</section>