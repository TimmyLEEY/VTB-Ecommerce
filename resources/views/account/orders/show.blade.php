@extends('account.layout')

@section('title', 'Order Details')

@section('content')

<link rel="stylesheet" href="{{ asset('css/customer-orders.css') }}">

@php

    $paymentReview = !$order->confirmed_at
        && $order->latestPayment
        && (
            $order->latestPayment->requires_review
            || $order->latestPayment->provider_status === 'success'
        );

    $exceptional = in_array(
        $order->fulfillment_status->value,
        ['delivery_failed', 'returned', 'cancelled'],
        true
    );

    $paused = $order->isCancelled()
        || $order->isExpired()
        || $exceptional
        || $paymentReview
        || $order->status->value === 'on_hold'
        || in_array($order->payment_status->value, [
            'refunded',
            'disputed',
            'review_required'
        ], true);

    $displayStatus = match (true) {

        $paymentReview => 'Payment under review',

        $order->isCancelled() => 'Order cancelled',

        $order->isExpired() => 'Reservation expired',

        $order->payment_status->value === 'refunded'
            => 'Payment refunded',

        $order->payment_status->value === 'disputed'
            => 'Payment disputed',

        $order->status->value === 'on_hold'
            => 'Order on hold',

        $order->isDelivered()
            => 'Your order has arrived',

        !$order->confirmed_at
            => $order->payment_status->label(),

        default => $order->fulfillment_status->label(),

    };


        $showShipmentTracking = $order->confirmed_at !== null
        && !$order->isCancelled()
        && !$order->isExpired()
        && !in_array(
            $order->fulfillment_status->value,
            ['cancelled', 'returned'],
            true
        )
        && !in_array(
            $order->payment_status->value,
            ['refunded', 'disputed', 'review_required'],
            true
        );

    $safeTrackingUrl = null;

    if (
        $showShipmentTracking
        && $order->tracking_url
        && $order->tracking_number
    ) {

        $trackingParts = parse_url(
            $order->tracking_url
        );

        if (
            $trackingParts
            && strtolower(
                $trackingParts['scheme'] ?? ''
            ) === 'https'
            && !empty($trackingParts['host'])
            && !isset($trackingParts['user'])
            && !isset($trackingParts['pass'])
            && filter_var(
                $order->tracking_url,
                FILTER_VALIDATE_URL
            )
        ) {

            $safeTrackingUrl = $order->tracking_url;

        }
    }

@endphp

<div class="vo-page">

    <!-- Back Navigation -->

    <a href="{{ route('account.orders') }}"
       class="vo-back">

        ← Back to my orders

    </a>

    <!-- Page Heading -->

    <header class="vo-hero">

        <div>

            <span class="vo-eyebrow">
                YOUR PURCHASE
            </span>

            <h1>Order details.</h1>

            <p>{{ $order->order_number }}</p>

            <p>
                Placed on
                {{ $order->created_at
                    ->timezone('Africa/Lagos')
                    ->format('d F Y') }}
            </p>

        </div>

        @if($canDownloadReceipt)

            <a href="{{ route('account.orders.receipt', $order->public_id) }}"
               class="vo-button vo-outline">

                <svg width="17"
                     height="17"
                     viewBox="0 0 24 24"
                     fill="none"
                     stroke="currentColor"
                     stroke-width="1.5"
                     aria-hidden="true">

                    <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>

                    <path d="M14 2v6h6M8 13h8M8 17h8"/>

                </svg>

                View receipt

            </a>

        @endif

    </header>

    <!-- Current Order Status -->

    <section class="vo-detail-banner">

        <span class="vo-eyebrow">
            CURRENT STATUS
        </span>

        <h2>{{ $displayStatus }}.</h2>

        <p>

            @if($paymentReview)

                Your payment requires additional verification.
                Please do not make another payment for this order.

            @elseif($order->isCancelled())

                This order has been cancelled.

            @elseif($order->isExpired())

                The payment reservation for this order has expired.

                @elseif(
    $order->fulfillment_status->value === 'delivery_failed'
)

    Your delivery could not be completed.
    Our team will provide further information
    regarding the next delivery attempt.

            @elseif($paused)

                Please review the latest order and payment
                information below.

            @elseif($order->isDelivered())

                Thank you for shopping with VTB.
                We hope you enjoy your selected pieces.

            @elseif($order->confirmed_at)

                {{ $order->shipping_message
                    ?: 'We will keep you updated as your order progresses.' }}

            @else

                Your order will be prepared once your payment
                has been successfully verified.

            @endif

        </p>

    </section>

    <div class="vo-detail-grid">

        <div class="vo-detail-main">

            <!-- Delivery Tracker -->

            <section class="vo-panel"
                     id="delivery-tracker">

                <div class="vo-panel-heading">

                    <span class="vo-eyebrow">
                        DELIVERY PROGRESS
                    </span>

                    <h2>Track your order.</h2>

                    <p>
                        Follow your purchase from confirmation
                        to delivery.
                    </p>

                </div>

                <div class="vo-timeline">

                    @php
                        $currentAssigned = false;
                    @endphp

                    @foreach($timeline as $step)

                        @php

                            $current = !$paused
                                && !$step['complete']
                                && !$currentAssigned;

                            if ($current) {
                                $currentAssigned = true;
                            }

                        @endphp

                        <div class="vo-timeline-item
                            {{ $step['complete'] ? 'vo-complete' : '' }}
                            {{ $current ? 'vo-current' : '' }}">

                            <div class="vo-timeline-dot">

                                @if($step['complete'])

                                    <svg width="14"
                                         height="14"
                                         viewBox="0 0 24 24"
                                         fill="none"
                                         stroke="currentColor"
                                         stroke-width="2"
                                         stroke-linecap="round"
                                         stroke-linejoin="round"
                                         aria-hidden="true">

                                        <path d="m5 12 4 4L19 6"/>

                                    </svg>

                                @endif

                            </div>

                            <div class="vo-timeline-content">

                                <h3>{{ $step['title'] }}</h3>

                                <p>

                                    @if($step['complete'])

                                        {{ $step['description'] }}

                                    @elseif($current)

                                        Awaiting the next update.

                                    @else

                                        Not yet completed.

                                    @endif

                                </p>

                                @if($step['date'])

                                    <time datetime="{{ $step['date']->toIso8601String() }}">

                                        {{ $step['date']
                                            ->timezone('Africa/Lagos')
                                            ->format('d M Y, h:i A') }}

                                    </time>

                                @endif

                            </div>

                            @if($current)

                                <span class="vo-current-label">
                                    NEXT
                                </span>

                            @endif

                        </div>

                    @endforeach

                </div>

                @if($paused)

                    <div class="vo-notice">

                        Normal order progression is currently
                        paused. Please refer to the current
                        order status above.

                    </div>

                @endif

                @if(
                    $order->confirmed_at
                    && !$paused
                    && !$order->isDelivered()
                )

                    <a href="{{ route('account.orders.show', $order->public_id) }}#delivery-tracker"
                       class="vo-text-link">

                        Refresh delivery status ↻

                    </a>

                @endif

            </section>


            @if($showShipmentTracking)

    <section class="vo-panel vo-shipment-panel">

        <div class="vo-panel-heading">

            <span class="vo-eyebrow">
                SHIPMENT INFORMATION
            </span>

            <h2>Delivery & tracking.</h2>

            <p>
                Find your delivery partner and shipment details.
            </p>

        </div>

        <div class="vo-shipment-status">

            <div class="vo-shipment-icon">

                <svg width="26"
                     height="26"
                     viewBox="0 0 24 24"
                     fill="none"
                     stroke="currentColor"
                     stroke-width="1.5"
                     stroke-linecap="round"
                     stroke-linejoin="round"
                     aria-hidden="true">

                    <path d="M1 3h15v13H1z"/>

                    <path d="M16 8h4l3 4v4h-7z"/>

                    <circle cx="5.5"
                            cy="18.5"
                            r="2.5"/>

                    <circle cx="18.5"
                            cy="18.5"
                            r="2.5"/>

                </svg>

            </div>

            <div>

                <span>Current delivery status</span>

                <strong>
                    {{ $order->fulfillment_status->label() }}
                </strong>

            </div>

        </div>

        <div class="vo-shipment-information">

            <div class="vo-shipment-field">

                <span>Delivery partner</span>

                <strong>

                    {{ $order->courier_name
                        ?: 'Awaiting courier assignment' }}

                </strong>

            </div>

            <div class="vo-shipment-field">

                <span>Tracking number</span>

                <strong class="vo-tracking-number">

                    {{ $order->tracking_number
                        ?: 'Not available' }}

                </strong>

            </div>

            <div class="vo-shipment-field">

                <span>Dispatch date</span>

                <strong>

                    {{ $order->shipped_at
                        ? $order->shipped_at
                            ->copy()
                            ->timezone('Africa/Lagos')
                            ->format('d M Y, h:i A')
                        : 'Not yet dispatched' }}

                </strong>

            </div>

            <div class="vo-shipment-field">

                <span>Delivery date</span>

                <strong>

                    {{ $order->delivered_at
                        ? $order->delivered_at
                            ->copy()
                            ->timezone('Africa/Lagos')
                            ->format('d M Y, h:i A')
                        : 'Not yet delivered' }}

                </strong>

            </div>

        </div>

        @if($order->isDelivered())

            <div class="vo-shipment-message vo-shipment-success">

                <strong>Successfully delivered.</strong>

                <p>
                    Thank you for choosing VTB.
                    We hope you enjoy your selected pieces.
                </p>

            </div>

        @elseif(
            $order->fulfillment_status->value === 'delivery_failed'
        )

            <div class="vo-shipment-message vo-shipment-warning">

                <strong>Delivery unsuccessful.</strong>

                <p>
                    Please check your order updates for
                    information about the next delivery attempt.
                </p>

            </div>

        @elseif(!$order->courier_name)

            <div class="vo-shipment-message">

                <strong>Awaiting delivery arrangements.</strong>

                <p>
                    Your delivery partner's information will
                    appear here once assigned.
                </p>

            </div>

        @elseif(!$order->tracking_number)

            <div class="vo-shipment-message">

                <strong>Tracking number unavailable.</strong>

                <p>
                    Some delivery partners do not provide
                    online tracking. You can still follow
                    your delivery progress on this page.
                </p>

            </div>

        @endif

        @if($safeTrackingUrl)

            <a href="{{ $safeTrackingUrl }}"
               target="_blank"
               rel="noopener noreferrer"
               class="vo-button vo-full vo-track-button">

                Track with delivery partner

                <svg width="16"
                     height="16"
                     viewBox="0 0 24 24"
                     fill="none"
                     stroke="currentColor"
                     stroke-width="1.5"
                     stroke-linecap="round"
                     stroke-linejoin="round"
                     aria-hidden="true">

                    <path d="M7 17 17 7"/>

                    <path d="M7 7h10v10"/>

                </svg>

            </a>

            <p class="vo-tracking-disclaimer">

                Opens the external delivery partner's website.

            </p>

        @endif

        @if(!$order->isDelivered())

            <a href="{{ route('account.orders.show', $order->public_id) }}#delivery-tracker"
               class="vo-text-link vo-refresh-tracking">

                Refresh shipment information ↻

            </a>

        @endif

    </section>

@endif

            <!-- Purchased Products -->

            <section class="vo-panel">

                <div class="vo-panel-heading">

                    <span class="vo-eyebrow">
                        YOUR SELECTION
                    </span>

                    <h2>Purchased pieces.</h2>

                    <p>
                        {{ $order->item_count }}
                        {{ $order->item_count === 1 ? 'item' : 'items' }}
                        in this order.
                    </p>

                </div>

                @foreach($order->items as $item)

                    <article class="vo-product vo-detail-product">

                        <div class="vo-product-image">

                          @if($item->image_url)

    <img src="{{ $item->image_url }}"
         alt="{{ $item->product_name }}"
         loading="lazy">

                            @else

                                <span>VTB</span>

                            @endif

                        </div>

                        <div class="vo-product-info">

                            <h3>{{ $item->product_name }}</h3>

                            <p>Colour: {{ $item->color }}</p>

                            <p>Size: {{ $item->size }}</p>

                            <p>Quantity: {{ $item->quantity }}</p>

                            <strong>

                                {{ $order->formatMoney(
                                    $item->total_minor
                                ) }}

                            </strong>

                            @if($item->refunded_quantity > 0)

                                <p>
                                    Refunded quantity:
                                    {{ $item->refunded_quantity }}
                                </p>

                            @endif

                            @if($item->product_slug)

                                <a href="{{ route('shop.show', $item->product_slug) }}"
                                   class="vo-text-link">

                                    Shop this piece again ↗

                                </a>

                            @endif

                        </div>

                    </article>

                @endforeach

            </section>

            <!-- Order Activity -->

            <section class="vo-panel">

                <div class="vo-panel-heading">

                    <span class="vo-eyebrow">
                        ORDER HISTORY
                    </span>

                    <h2>Latest updates.</h2>

                </div>

                @forelse($order->customerTimeline->reverse() as $event)

                    <div class="vo-activity">

                        <div>

                            <strong>
                                {{ $event->new_status_label }}
                            </strong>

                           <p>

    {{ $event->customer_message
        ?: 'Order status updated.' }}

</p>

                        </div>

                        <time datetime="{{ $event->created_at->toIso8601String() }}">

                            {{ $event->created_at
                                ->timezone('Africa/Lagos')
                                ->format('d M Y, h:i A') }}

                        </time>

                    </div>

                @empty

                    <p class="vo-muted">

                        Additional updates will appear here
                        as your order progresses.

                    </p>

                @endforelse

            </section>

        </div>

        <!-- Order Information -->

        <aside class="vo-detail-sidebar">

            <!-- Payment Summary -->

            <section class="vo-panel">

                <div class="vo-panel-heading">

                    <span class="vo-eyebrow">
                        PAYMENT INFORMATION
                    </span>

                    <h2>Order summary.</h2>

                </div>

                <span class="vo-status">

                    <span></span>

                    {{ $order->payment_status->label() }}

                </span>

                <div class="vo-summary">

                    <div>

                        <span>Subtotal</span>

                        <strong>
                            {{ $order->subtotal_formatted }}
                        </strong>

                    </div>

                    @if($order->discount_minor > 0)

                        <div>

                            <span>Discount</span>

                            <strong>
                                −{{ $order->discount_formatted }}
                            </strong>

                        </div>

                    @endif

                    <div>

                        <span>Delivery</span>

                        <strong>
                            {{ $order->shipping_fee_formatted }}
                        </strong>

                    </div>

                    @if($order->tax_minor > 0)

                        <div>

                            <span>Tax</span>

                            <strong>

                                {{ $order->formatMoney(
                                    $order->tax_minor
                                ) }}

                            </strong>

                        </div>

                    @endif

                    <div class="vo-summary-total">

                        <span>Order total</span>

                        <strong>
                            {{ $order->total_formatted }}
                        </strong>

                    </div>

                    <div>

                        <span>Amount paid</span>

                        <strong>
                            {{ $order->paid_formatted }}
                        </strong>

                    </div>

                    @if($order->refunded_minor > 0)

                        <div>

                            <span>Refunded</span>

                            <strong>
                                {{ $order->refunded_formatted }}
                            </strong>

                        </div>

                        <div>

                            <span>Net payment</span>

                            <strong>

                                {{ $order->formatMoney(
                                    $order->net_paid_minor
                                ) }}

                            </strong>

                        </div>

                    @endif

                </div>

                @if($order->paid_at)

                    <p class="vo-muted">

                        Payment received on

                        {{ $order->paid_at
                            ->timezone('Africa/Lagos')
                            ->format('d F Y, h:i A') }}

                    </p>

                @endif

                @if(
                    $order->canAttemptPayment()
                    && !$order->latestPayment
                    && !$paused
                )

                    <a href="{{ route('checkout.payment', $order->public_id) }}"
                       class="vo-button vo-full">

                        Complete payment →

                    </a>

                @elseif(
                    $order->latestPayment
                    && !$order->confirmed_at
                )

                    <a href="{{ route('checkout.processing', $order->public_id) }}"
                       class="vo-button vo-full">

                        Check payment status

                    </a>

                @endif

                @if($canDownloadReceipt)

                    <a href="{{ route('account.orders.receipt', $order->public_id) }}"
                       class="vo-button vo-outline vo-full">

                        View payment receipt ↗

                    </a>

                @endif

            </section>

            <!-- Delivery Address -->

            <section class="vo-panel">

                <div class="vo-panel-heading">

                    <span class="vo-eyebrow">
                        SHIPPING INFORMATION
                    </span>

                    <h2>Delivery address.</h2>

                </div>

                @if($order->shippingAddress)

                    @php
                        $address = $order->shippingAddress;
                    @endphp

                    <div class="vo-address">

                        <strong>
                            {{ $address->recipient_name }}
                        </strong>

                        <p>{{ $address->address_line_1 }}</p>

                        @if($address->address_line_2)

                            <p>{{ $address->address_line_2 }}</p>

                        @endif

                        <p>
                            {{ $address->city }},
                            {{ $address->state }}
                        </p>

                        <p>{{ $address->country_name }}</p>

                        @if($address->postal_code)

                            <p>{{ $address->postal_code }}</p>

                        @endif

                        @if($address->landmark)

                            <p>
                                Landmark: {{ $address->landmark }}
                            </p>

                        @endif

                        <p>{{ $address->phone }}</p>

                    </div>

                @else

                    <p class="vo-muted">
                        Delivery address unavailable.
                    </p>

                @endif

                @if($order->usesManualDelivery())

                    <div class="vo-notice">

                        Delivery arrangements and charges
                        will be communicated separately
                        by our team.

                    </div>

                @endif

            </section>

            <!-- Delivery Method -->

            <section class="vo-panel">

                <div class="vo-panel-heading">

                    <span class="vo-eyebrow">
                        DELIVERY METHOD
                    </span>

                    <h2>Shipping details.</h2>

                </div>

                <div class="vo-address">

                    <strong>

                        {{ $order->shipping_method
                            ?: 'Delivery arrangement' }}

                    </strong>

                    @if($order->shipping_zone_name)

                        <p>
                            Delivery zone:
                            {{ $order->shipping_zone_name }}
                        </p>

                    @endif

                   @if(
    $order->delivery_days_min !== null
    && $order->delivery_days_max !== null
    && $order->delivery_days_min >= 0
    && $order->delivery_days_max >= $order->delivery_days_min
)

                        <p>

                            Estimated delivery duration:

                           @if(
    $order->delivery_days_min === 0
    && $order->delivery_days_max === 0
)

    Same-day delivery

@elseif($order->delivery_days_min === $order->delivery_days_max)

                                {{ $order->delivery_days_min }} days

                            @else

                                {{ $order->delivery_days_min }}
                                –
                                {{ $order->delivery_days_max }} days

                            @endif

                        </p>

                    @endif

                    @if($order->shipping_message)

                        <p>{{ $order->shipping_message }}</p>

                    @endif

                </div>

            </section>

            <a href="{{ route('shop.index') }}"
               class="vo-button vo-outline vo-full">

                Continue shopping ↗

            </a>

        </aside>

    </div>

</div>

@endsection