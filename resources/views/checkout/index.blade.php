
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>Secure Checkout | VTB</title>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body class="vtb-checkout">

    <header class="co-header">
        <a href="{{ route('home') }}" class="co-brand">VTB<span>.</span></a>

        <div class="co-header-security">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                <rect x="5" y="10" width="14" height="11" rx="2"/>
                <path d="M8 10V6a4 4 0 0 1 8 0v4"/>
            </svg>
            Secure checkout
        </div>

        <a href="{{ route('cart.index') }}" class="co-header-link">
            Back to bag
        </a>
    </header>

    <main class="co-container">

        <nav class="co-steps">
            <a href="{{ route('cart.index') }}">Shopping bag</a>
            <span>/</span>
            <strong>Checkout</strong>
            <span>/</span>
            <span>Payment</span>
            <span>/</span>
            <span>Confirmation</span>
        </nav>

        <div class="co-intro">
            <span class="co-eyebrow">THE FINAL DETAILS</span>
            <h1>Make it yours.</h1>
            <p>Complete your selection and leave the rest to us.</p>
        </div>

        @if ($errors->any())
            <div class="co-alert co-alert-error">
                @foreach ($errors->all() as $error)
                    <p>{{ $error }}</p>
                @endforeach
            </div>
        @endif

        <form
            method="POST"
            action="{{ route('checkout.store') }}"
            id="checkout-form"
            data-preview-url="{{ route('checkout.preview') }}"
            data-card-enabled="{{ $cardEnabled ? '1' : '0' }}"
        >
            @csrf

            <input
                type="hidden"
                name="checkout_token"
                id="checkout-token"
                value="{{ $preview['checkout_token'] ?? '' }}"
            >

            <input
                type="hidden"
                name="checkout_fingerprint"
                id="checkout-fingerprint"
                value="{{ $preview['checkout_fingerprint'] ?? '' }}"
            >

            <div class="co-layout">

                <div class="co-details">

                    <!-- Contact information -->

                    <section class="co-section">

                        <div class="co-section-heading">
                            <span class="co-number">01</span>
                            <h2>Contact information</h2>
                        </div>

                        <div class="co-contact">
                            <div class="co-avatar">
                                {{ strtoupper(substr($customer->name, 0, 1)) }}
                            </div>

                            <div>
                                <strong>{{ $customer->name }}</strong>
                                <p>{{ $customer->email }}</p>
                                <p>{{ $customer->phone ?? 'No phone number added' }}</p>
                            </div>

                            <a href="{{ route('account.profile') }}" class="co-text-link">
                                Edit
                            </a>
                        </div>

                    </section>

                    <!-- Delivery address -->

                    <section class="co-section">

                        <div class="co-section-heading">
                            <span class="co-number">02</span>
                            <h2>Delivery address</h2>
                        </div>

                        @forelse ($addresses as $address)

                            <label class="co-address">

                                <input
                                    type="radio"
                                    name="address_id"
                                    value="{{ $address->id }}"
                                    @checked($selectedAddress?->id === $address->id)
                                    required
                                >

                                <div class="co-address-content">

                                    <div class="co-address-title">
                                        <strong>
                                            {{ $address->label ?? 'Delivery address' }}
                                        </strong>

                                        @if ($address->is_default)
                                            <span class="co-tag">Default</span>
                                        @endif
                                    </div>

                                    <p>{{ $address->recipient_name }}</p>
                                    <p>{{ $address->address_line_1 }}</p>

                                    @if ($address->address_line_2)
                                        <p>{{ $address->address_line_2 }}</p>
                                    @endif

                                    <p>
                                        {{ $address->city }},
                                        {{ $address->state }}
                                    </p>

                                    <p>{{ $address->phone }}</p>

                                </div>

                            </label>

                        @empty

                            <div class="co-alert">
                                Please add a delivery address before continuing.
                            </div>

                        @endforelse

                        <a href="{{ route('account.addresses') }}" class="co-text-link">
                            + Manage delivery addresses
                        </a>

                    </section>

                    <!-- Delivery method -->

                    <section class="co-section">

                        <div class="co-section-heading">
                            <span class="co-number">03</span>
                            <h2>Delivery method</h2>
                        </div>

                        <div class="co-delivery">

                            <div class="co-delivery-icon">
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                                    <path d="M2 5h13v12H2zM15 9h4l3 4v4h-7"/>
                                    <circle cx="6" cy="18" r="2"/>
                                    <circle cx="18" cy="18" r="2"/>
                                </svg>
                            </div>

                            <div>
                                <strong id="shipping-method">
                                    {{ $preview['shipping']['shipping_method'] ?? 'Delivery arrangement' }}
                                </strong>

                                <p id="shipping-message">
                                    {{ $preview['shipping']['message'] ?? 'Select your delivery address to continue.' }}
                                </p>
                            </div>

                        </div>

                    </section>

                    <!-- Order note -->

                    <section class="co-section">

                        <div class="co-section-heading">
                            <span class="co-number">04</span>
                            <h2>Anything else?</h2>
                        </div>

                        <label for="customer-note" class="co-field-label">
                            Order instructions (optional)
                        </label>

                        <textarea
                            id="customer-note"
                            name="customer_note"
                            maxlength="500"
                            rows="4"
                            placeholder="Special delivery instructions or additional information..."
                        ></textarea>

                        <div class="co-field-footer">
                            <span>Maximum 500 characters</span>
                            <span id="note-count">0 / 500</span>
                        </div>

                    </section>

                    <div class="co-payment-notice">

                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5">
                            <path d="M12 2l9 4v6c0 5-9 10-9 10S3 17 3 12V6z"/>
                            <path d="M8 12l3 3 5-6"/>
                        </svg>

                        <div>
                            <strong>Your information is protected.</strong>
                            <p>
                                Payments are processed securely through Paystack.
                                VTB does not store your card details.
                            </p>
                        </div>

                    </div>

                </div>

                <!-- Order summary -->

                <aside class="co-summary">

                    <div class="co-summary-heading">
                        <span class="co-eyebrow">CURATED BY YOU</span>
                        <h2>Your selection.</h2>
                        <p id="summary-item-count">
                            {{ $preview['item_count'] ?? 0 }} items
                        </p>
                    </div>

                    <div class="co-summary-items" id="summary-items">

                        @foreach ($preview['items'] ?? [] as $item)

                            <article class="co-product">

                                <div class="co-product-image">
                                    <img
                                        src="{{ $item['image_url'] }}"
                                        alt="{{ $item['product_name'] }}"
                                        loading="lazy"
                                    >
                                    <span class="co-quantity">
                                        {{ $item['quantity'] }}
                                    </span>
                                </div>

                                <div class="co-product-info">

                                    <h3>{{ $item['product_name'] }}</h3>

                                    <p>
                                        {{ $item['color'] }} /
                                        {{ $item['size'] }}
                                    </p>

                                    <span>
                                        {{ $item['unit_price_formatted'] }} each
                                    </span>

                                    <strong>
                                        {{ $item['total_formatted'] }}
                                    </strong>

                                </div>

                            </article>

                        @endforeach

                    </div>

                    <div class="co-totals">

                        <div class="co-total-row">
                            <span>Subtotal</span>
                            <strong id="summary-subtotal">
                                {{ $preview['subtotal_formatted'] ?? '—' }}
                            </strong>
                        </div>

                        <div class="co-total-row">
                            <span>Discount</span>
                            <strong id="summary-discount">
                                {{ $preview['discount_formatted'] ?? '—' }}
                            </strong>
                        </div>

                        <div class="co-total-row">
                            <span>Delivery</span>
                            <strong id="summary-shipping">
                                {{ $preview['shipping_fee_formatted'] ?? '—' }}
                            </strong>
                        </div>

                        <div class="co-total-row">
                            <span>Tax</span>
                            <strong id="summary-tax">
                                {{ $preview['tax_formatted'] ?? '—' }}
                            </strong>
                        </div>

                    </div>

                    <div class="co-grand-total">
                        <span>Total payable</span>
                        <strong id="summary-total">
                            {{ $preview['total_formatted'] ?? '—' }}
                        </strong>
                    </div>

                    <div
                        id="checkout-error"
                        class="co-alert co-alert-error"
                        role="alert"
                        @if (!$checkoutError) hidden @endif
                    >
                        {{ $checkoutError }}
                    </div>

                    <button
                        type="submit"
                        class="co-button"
                        id="checkout-submit"
                        @disabled(!$preview || !$cardEnabled)
                    >
                        <span>Continue to payment</span>
                        <span aria-hidden="true">→</span>
                    </button>

                    @unless ($cardEnabled)
                        <p class="co-small-print">
                            Card payment is currently unavailable.
                        </p>
                    @endunless

                    <p class="co-small-print">
                        Your order total will be validated before payment.
                    </p>

                    <div class="co-secured">
                        SECURE PAYMENTS BY <strong>paystack</strong>
                    </div>

                </aside>

            </div>

        </form>

    </main>

    <footer class="co-footer">
        <span>© {{ date('Y') }} VTB. All rights reserved.</span>
        <span>Designed for individuality.</span>
    </footer>

</body>
</html>
