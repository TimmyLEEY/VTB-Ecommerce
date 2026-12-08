<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>Payment | VTB</title>

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

@php
    $expired = $order->isExpired()
        || $remainingSeconds <= 0;

    $underReview = $payment?->isUnderReview() ?? false;

    $reconciliationRequired =
        ($requiresReconciliation ?? false)
        || $underReview;

    $canContinue = $cardEnabled
        && !$expired
        && !$reconciliationRequired
        && $order->status->value === 'awaiting_payment'
        && (
            !$payment
            || (
                $payment->status->value === 'awaiting_payment'
                && !$payment->isUnderReview()
                && !$payment->isPastExpiry()
                && $payment->hasHostedCheckout()
                && $payment->requested_channel === 'card'
            )
        );
@endphp

<body class="vtb-checkout">

    <header class="co-header">
        <a href="{{ route('home') }}" class="co-brand">
            VTB<span>.</span>
        </a>

        <span class="co-header-security">
            Secure payment
        </span>

        <a href="{{ route('account.index') }}" class="co-header-link">
            My account
        </a>
    </header>

    <main
        class="co-container"
        id="payment-page"
        data-status-url="{{ route('checkout.payment.status', $order->public_id) }}"
        data-verify-url="{{ route('checkout.payment.verify', $order->public_id) }}"
        data-remaining="{{ $remainingSeconds }}"
        data-has-payment="{{ $payment ? '1' : '0' }}"
        data-auto-verify="{{ session('verify_payment') && $payment ? '1' : '0' }}"
        data-review="{{ $reconciliationRequired ? '1' : '0' }}"
    >

        <nav class="co-steps">
            <span>Shopping bag</span>
            <span>/</span>

            <a href="{{ route('checkout.index') }}">
                Checkout
            </a>

            <span>/</span>
            <strong>Payment</strong>
            <span>/</span>
            <span>Confirmation</span>
        </nav>

        <div class="co-intro">

            @if ($reconciliationRequired)

                <span class="co-eyebrow">
                    PAYMENT CONFIRMATION
                </span>

                <h1>We're reviewing your payment.</h1>

                <p>
                    Your existing payment requires additional
                    confirmation. Please do not pay for this
                    order again.
                </p>

            @elseif ($expired)

                <span class="co-eyebrow">
                    RESERVATION ENDED
                </span>

                <h1>Your checkout has expired.</h1>

                <p>
                    Return to checkout to create a new order.
                </p>

            @else

                <span class="co-eyebrow">
                    ONE LAST STEP
                </span>

                <h1>Complete your payment.</h1>

                <p>
                    Your selection is reserved while you
                    complete payment.
                </p>

            @endif

        </div>

        @if ($isTestMode)
            <div class="co-alert">
                Test payment environment. Use Paystack test
                card details only. No real payment is required.
            </div>
        @endif

        @if ($errors->any())
            <div class="co-alert co-alert-error">
                @foreach ($errors->all() as $error)
                    <p>{{ $error }}</p>
                @endforeach
            </div>
        @endif

        @if (session('status'))
            <div class="co-alert">
                {{ session('status') }}
            </div>
        @endif

        @if ($expired && $reconciliationRequired)

            <div class="co-alert">

                <strong>
                    Your previous payment is still being reviewed.
                </strong>

                <p>
                    You may continue shopping and place a
                    separate order. Your previous payment
                    record will remain available for investigation.
                    Please review your shopping bag to avoid
                    purchasing the same items unintentionally.
                </p>

            </div>

        @endif

        <div class="co-layout">

            <div class="co-details">

                <div class="co-reservation">

                    <div>

                        <span class="co-eyebrow">

                            @if ($expired)
                                RESERVATION ENDED
                            @elseif ($reconciliationRequired)
                                PAYMENT UNDER REVIEW
                            @else
                                INVENTORY RESERVED
                            @endif

                        </span>

                        <p id="reservation-message">

                            @if ($reconciliationRequired)

                                Please do not pay for this
                                order again.

                            @elseif ($expired)

                                Your payment window has ended.

                            @else

                                Complete payment before
                                the reservation expires.

                            @endif

                        </p>

                    </div>

                    <strong id="reservation-timer">
                        {{ $expired ? '00:00' : '--:--' }}
                    </strong>

                </div>

                @if (!$expired && !$reconciliationRequired)

                    <section class="co-section">

                        <div class="co-section-heading">
                            <span class="co-number">01</span>
                            <h2>Payment method</h2>
                        </div>

                        <form
                            method="POST"
                            action="{{ route('checkout.payment.initialize', $order->public_id) }}"
                            id="payment-form"
                        >

                            @csrf

                            <label class="co-payment-option">

                                <input
                                    type="radio"
                                    name="channel"
                                    value="card"
                                    checked
                                    @disabled(!$cardEnabled)
                                >

                                <div>

                                    <strong>
                                        Debit / Credit card
                                    </strong>

                                    <p>
                                        Pay securely through Paystack.
                                    </p>

                                    <div class="co-card-brands">
                                        <span>VISA</span>
                                        <span>mastercard</span>
                                        <span>verve</span>
                                    </div>

                                </div>

                            </label>

                            <div class="co-payment-option co-disabled">

                                <input type="radio" disabled>

                                <div>
                                    <strong>Bank transfer</strong>
                                    <p>Currently unavailable.</p>
                                </div>

                            </div>

                            <button
                                type="submit"
                                class="co-button"
                                id="payment-submit"
                                @disabled(!$canContinue)
                            >

                                <span>
                                    {{ $payment
                                        ? 'Resume secure payment'
                                        : 'Pay securely' }}
                                </span>

                                <span>
                                    ₦{{ number_format(
                                        $order->total_minor / 100,
                                        2
                                    ) }} →
                                </span>

                            </button>

                        </form>

                    </section>

                @else

                    <section class="co-section">

                        <div class="co-section-heading">
                            <span class="co-number">01</span>
                            <h2>Payment unavailable</h2>
                        </div>

                        <p class="co-small-print">

                            @if ($reconciliationRequired)

                                Additional payments for this
                                order are disabled while its
                                payment status is being reviewed.

                            @else

                                This reservation has expired.
                                A new checkout is required.

                            @endif

                        </p>

                        @if ($expired)

                            <a
                                href="{{ route('checkout.index') }}"
                                class="co-button"
                            >
                                <span>Start a new checkout</span>
                                <span>→</span>
                            </a>

                            <a
                                href="{{ route('home') }}"
                                class="co-button co-button-outline"
                            >
                                Continue shopping
                            </a>

                        @endif

                    </section>

                @endif

                <section class="co-section">

                    <div class="co-section-heading">
                        <span class="co-number">02</span>
                        <h2>Payment status</h2>
                    </div>

                    <div
                        class="co-status-box"
                        id="payment-status-box"
                    >

                        <span class="co-status-dot"></span>

                        <div>

                            <strong id="payment-status-title">

                                @if ($reconciliationRequired)

                                    Payment under review

                                @elseif ($expired)

                                    Reservation expired

                                @else

                                    Awaiting payment

                                @endif

                            </strong>

                            <p
                                id="payment-status-message"
                                role="status"
                            >

                                @if ($reconciliationRequired)

                                    Your payment requires
                                    additional confirmation.
                                    Please do not pay for
                                    this order again.

                                @elseif ($expired)

                                    Your payment window has ended.

                                @else

                                    Your order will be confirmed
                                    after successful verification.

                                @endif

                            </p>

                        </div>

                    </div>

                    @if ($payment)

                        <button
                            type="button"
                            class="co-button co-button-outline"
                            id="verify-payment"
                        >
                            Check payment status
                        </button>

                    @endif

                    <p class="co-small-print">

                        @if ($reconciliationRequired)

                            Your payment record is retained
                            for reconciliation.

                        @else

                            Already completed payment?
                            Check its status before
                            attempting to pay again.

                        @endif

                    </p>

                </section>

            </div>

            <aside class="co-summary">

                <div class="co-summary-heading">

                    <span class="co-eyebrow">
                        YOUR ORDER
                    </span>

                    <h2>Order summary.</h2>

                    <p>{{ $order->order_number }}</p>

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

                                <h3>
                                    {{ $item->product_name }}
                                </h3>

                                <p>
                                    {{ $item->color }}
                                    /
                                    {{ $item->size }}
                                </p>

                                <strong>
                                    ₦{{ number_format(
                                        $item->total_minor / 100,
                                        2
                                    ) }}
                                </strong>

                            </div>

                        </article>

                    @endforeach

                </div>

                <div class="co-totals">

                    <div class="co-total-row">

                        <span>Subtotal</span>

                        <strong>
                            ₦{{ number_format(
                                $order->subtotal_minor / 100,
                                2
                            ) }}
                        </strong>

                    </div>

                    <div class="co-total-row">

                        <span>Discount</span>

                        <strong>
                            ₦{{ number_format(
                                $order->discount_minor / 100,
                                2
                            ) }}
                        </strong>

                    </div>

                    <div class="co-total-row">

                        <span>Delivery</span>

                        <strong>
                            {{ $order->shipping_mode->value === 'manual'
                                ? 'Arranged separately'
                                : '₦' . number_format(
                                    $order->shipping_fee_minor / 100,
                                    2
                                ) }}
                        </strong>

                    </div>

                    <div class="co-total-row">

                        <span>Tax</span>

                        <strong>
                            ₦{{ number_format(
                                $order->tax_minor / 100,
                                2
                            ) }}
                        </strong>

                    </div>

                </div>

                <div class="co-grand-total">

                    <span>
                        {{ $expired || $reconciliationRequired
                            ? 'Order total'
                            : 'Total payable' }}
                    </span>

                    <strong>
                        ₦{{ number_format(
                            $order->total_minor / 100,
                            2
                        ) }}
                    </strong>

                </div>

                <div class="co-secured">

                    SECURE PAYMENTS BY
                    <strong>paystack</strong>

                </div>

            </aside>

        </div>

    </main>

    <footer class="co-footer">

        <span>© {{ date('Y') }} VTB.</span>

        <span>Designed for individuality.</span>

    </footer>

</body>
</html>