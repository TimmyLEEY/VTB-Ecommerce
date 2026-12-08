
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Order Confirmed | VTB</title>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body class="vtb-checkout">

    <header class="co-header">
        <a href="{{ route('home') }}" class="co-brand">VTB<span>.</span></a>
        <span class="co-header-security">Order confirmation</span>
        <a href="{{ route('account.index') }}" class="co-header-link">
            My account
        </a>
    </header>

    <main class="co-container">

        <section class="co-confirmation-hero">

            <div class="co-success-icon">
                <svg viewBox="0 0 48 48" fill="none">
                    <circle cx="24" cy="24" r="22" stroke="currentColor" stroke-width="1"/>
                    <path
                        d="M14 24l7 7 14-15"
                        stroke="currentColor"
                        stroke-width="2"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                    />
                </svg>
            </div>

            <span class="co-eyebrow">PAYMENT CONFIRMED</span>

            <h1>Good taste.<br>Great choice.</h1>

            <p>
                Thank you, {{ $order->customer_name }}.
                Your payment has been confirmed and your order is now with us.
            </p>

            <div class="co-order-reference">
                <span>ORDER NUMBER</span>
                <strong>{{ $order->order_number }}</strong>
            </div>

        </section>

        <div class="co-layout">

            <div class="co-details">

                <section class="co-section">

                    <div class="co-section-heading">
                        <span class="co-number">01</span>
                        <h2>What's next?</h2>
                    </div>

                    <div class="co-timeline">

                        <div class="co-timeline-item co-timeline-complete">
                            <span class="co-timeline-dot"></span>
                            <div>
                                <strong>Order confirmed</strong>
                                <p>Your payment has been successfully verified.</p>
                            </div>
                        </div>

                        <div class="co-timeline-item">
                            <span class="co-timeline-dot"></span>
                            <div>
                                <strong>Preparing your order</strong>
                                <p>Our team will prepare your selected items.</p>
                            </div>
                        </div>

                        <div class="co-timeline-item">
                            <span class="co-timeline-dot"></span>
                            <div>
                                <strong>Delivery arrangement</strong>
                                <p>
                                    {{ $order->shipping_message ?? 'Your order will be prepared for delivery.' }}
                                </p>
                            </div>
                        </div>

                    </div>

                </section>

                <section class="co-section">

                    <div class="co-section-heading">
                        <span class="co-number">02</span>
                        <h2>Delivery information</h2>
                    </div>

                    @foreach ($order->addresses->where('type', 'shipping') as $address)

                        <div class="co-confirmation-address">
                            <strong>{{ $address->recipient_name }}</strong>
                            <p>{{ $address->address_line_1 }}</p>

                            @if ($address->address_line_2)
                                <p>{{ $address->address_line_2 }}</p>
                            @endif

                            <p>
                                {{ $address->city }},
                                {{ $address->state }},
                                {{ $address->country_name }}
                            </p>

                            <p>{{ $address->phone }}</p>
                        </div>

                    @endforeach

                </section>

               <div class="co-confirmation-actions">

    <a href="{{ route('account.orders.show', $order->public_id) }}"
       class="co-button">

        Track my order

        <span>→</span>

    </a>

    <a href="{{ route('account.orders') }}"
       class="co-button co-button-outline">

        View order history

    </a>

    <a href="{{ route('shop.index') }}"
       class="co-button co-button-outline">

        Continue shopping

        <span>↗</span>

    </a>

</div>

            </div>

            <aside class="co-summary">

                <div class="co-summary-heading">
                    <span class="co-eyebrow">ORDER CONFIRMED</span>
                    <h2>Your pieces.</h2>
                    <p>{{ $order->item_count }} items</p>
                </div>

                <div class="co-summary-items">

                    @foreach ($order->items as $item)

                        <article class="co-product">

                            <div class="co-product-image">
                                <img
                                    src="{{ asset($item->image_path) }}"
                                    alt="{{ $item->product_name }}"
                                >

                                <span class="co-quantity">
                                    {{ $item->quantity }}
                                </span>
                            </div>

                            <div class="co-product-info">

                                <h3>{{ $item->product_name }}</h3>

                                <p>{{ $item->color }} / {{ $item->size }}</p>

                                <strong>
                                    ₦{{ number_format($item->total_minor / 100, 2) }}
                                </strong>

                            </div>

                        </article>

                    @endforeach

                </div>

                <div class="co-grand-total">
                    <span>Amount paid</span>
                    <strong>
                        ₦{{ number_format($order->paid_minor / 100, 2) }}
                    </strong>
                </div>

                <div class="co-paid-label">
                    ✓ Payment successfully verified
                </div>

                @if ($order->shipping_mode->value === 'manual')
                    <p class="co-small-print">
                        Delivery charges will be arranged separately.
                    </p>
                @endif

            </aside>

        </div>

    </main>

    <footer class="co-footer">
        <span>© {{ date('Y') }} VTB.</span>
        <span>Designed for individuality.</span>
    </footer>

</body>
</html>
