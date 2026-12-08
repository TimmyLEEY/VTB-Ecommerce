@extends('admin.layout')

@section('title', 'Order ' . $order->order_number)
@section('breadcrumb', 'Order Details')

@push('styles')
    <link rel="stylesheet"
          href="{{ asset('css/admin-orders.css') }}">
@endpush

@section('content')

@php

    $statusTone = static function (string $status): string {

        return match ($status) {

            'paid',
            'confirmed',
            'completed',
            'delivered',
            'successful' => 'green',

            'awaiting_payment',
            'unpaid',
            'pending',
            'on_hold',
            'awaiting_dispatch',
            'partially_refunded' => 'amber',

            'processing',
            'preparing',
            'packed',
            'shipped',
            'out_for_delivery' => 'blue',

            'failed',
            'delivery_failed',
            'review_required',
            'disputed',
            'cancelled' => 'red',

            default => 'neutral',

        };

    };

@endphp

<div class="vo-page">

    {{-- PAGE HEADER --}}

    <a href="{{ route('admin.orders.index') }}"
       class="vo-back-link">

        <i data-lucide="arrow-left"></i>

        Back to orders

    </a>

    <div class="vo-page-header">

        <div>

            <span class="vo-eyebrow">
                COMMERCE / ORDER DETAILS
            </span>

            <h1>{{ $order->order_number }}</h1>

            <p>
                Placed on
                {{ $order->created_at?->format('d M Y, h:i A') }}
            </p>

        </div>

        <div class="vo-header-statuses">
            @if($order->isPaid())

    <a href="{{ route('admin.orders.invoice', $order) }}"
       class="vo-button vo-button-secondary">

        <i data-lucide="printer"></i>

        Print Invoice

    </a>

@endif

            <span class="vo-status vo-tone-{{ $statusTone($order->status->value) }}">

                <span class="vo-status-dot"></span>

                {{ $order->status->label() }}

            </span>

            <span class="vo-status vo-tone-{{ $statusTone($order->payment_status->value) }}">

                <span class="vo-status-dot"></span>

                {{ $order->payment_status->label() }}

            </span>

        </div>

    </div>


    {{-- ORDER SUMMARY --}}

    <div class="vo-stats-grid">

        <div class="vo-stat-card">

            <div class="vo-stat-top">

                <span>Order total</span>

                <div class="vo-stat-icon vo-tone-neutral">
                    <i data-lucide="wallet"></i>
                </div>

            </div>

            <strong class="vo-stat-value vo-detail-amount">

                {{ $order->total_formatted }}

            </strong>

            <small>
                {{ $order->item_count }} items purchased
            </small>

        </div>

        <div class="vo-stat-card">

            <div class="vo-stat-top">

                <span>Amount paid</span>

                <div class="vo-stat-icon vo-tone-green">
                    <i data-lucide="credit-card"></i>
                </div>

            </div>

            <strong class="vo-stat-value vo-detail-amount">

                {{ $order->paid_formatted }}

            </strong>

            <small>
                {{ $order->payment_status->label() }}
            </small>

        </div>

        <div class="vo-stat-card">

            <div class="vo-stat-top">

                <span>Fulfillment</span>

                <div class="vo-stat-icon vo-tone-blue">
                    <i data-lucide="package"></i>
                </div>

            </div>

            <strong class="vo-stat-value vo-detail-status">

                {{ $order->fulfillment_status->label() }}

            </strong>

            <small>Current delivery progress</small>

        </div>

    </div>


    {{-- MAIN ORDER WORKSPACE --}}

    <div class="vo-detail-grid">

        <div class="vo-detail-main">

            {{-- PURCHASED PRODUCTS --}}

            <section class="vo-panel">

                <div class="vo-panel-header">

                    <div>

                        <h2>Order items</h2>

                        <p>Products purchased by this customer.</p>

                    </div>

                    <span class="vo-result-count">

                        {{ $order->items->count() }} lines

                    </span>

                </div>

                <div class="vo-items-list">

                    @forelse($order->items as $item)

                        <div class="vo-order-item">

                            <div class="vo-product-image">

                                @if($item->image_url)

                                    <img
                                        src="{{ $item->image_url }}"
                                        alt="{{ $item->product_name }}"
                                        loading="lazy"
                                        referrerpolicy="no-referrer"
                                    >

                                @else

                                    <i data-lucide="shirt"></i>

                                @endif

                            </div>

                            <div class="vo-product-info">

                                <strong>

                                    {{ $item->product_name ?? 'Product' }}

                                </strong>

                                <span>

                                    {{ $item->variant_description ?: 'Standard variant' }}

                                </span>

                                <small>

                                    SKU: {{ $item->sku ?? '—' }}

                                </small>

                                <small>

                                    {{ $item->unit_price_formatted }}
                                    × {{ $item->quantity }}

                                </small>

                            </div>

                            <div class="vo-product-price">

                                {{ $item->total_formatted }}

                            </div>

                        </div>

                    @empty

                        <div class="vo-detail-body">

                            <p class="vo-secondary-text">
                                No order items available.
                            </p>

                        </div>

                    @endforelse

                </div>


                {{-- FINANCIAL SUMMARY --}}

                <div class="vo-financial-summary">

                    <div class="vo-info-row">

                        <span>Subtotal</span>

                        <strong>
                            {{ $order->subtotal_formatted }}
                        </strong>

                    </div>

                    <div class="vo-info-row">

                        <span>Discount</span>

                        <strong>
                            {{ $order->discount_formatted }}
                        </strong>

                    </div>

                    <div class="vo-info-row">

                        <span>Shipping</span>

                        <strong>
                            {{ $order->shipping_fee_formatted }}
                        </strong>

                    </div>

                    <div class="vo-info-row">

                        <span>Tax</span>

                        <strong>
                            {{ $order->formatMoney($order->tax_minor) }}
                        </strong>

                    </div>

                    <div class="vo-info-row vo-total-row">

                        <span>Order total</span>

                        <strong>
                            {{ $order->total_formatted }}
                        </strong>

                    </div>

                    <div class="vo-info-row">

                        <span>Amount paid</span>

                        <strong>
                            {{ $order->paid_formatted }}
                        </strong>

                    </div>

                    <div class="vo-info-row">

                        <span>Refunded amount</span>

                        <strong>
                            {{ $order->refunded_formatted }}
                        </strong>

                    </div>

                    <div class="vo-info-row">

                        <span>Outstanding balance</span>

                        <strong>

                            {{ $order->formatMoney(
                                $order->outstanding_minor
                            ) }}

                        </strong>

                    </div>

                </div>

            </section>


            {{-- PAYMENT HISTORY --}}

            <section class="vo-panel">

                <div class="vo-panel-header">

                    <div>

                        <h2>Payment history</h2>

                        <p>
                            Transaction attempts and verification.
                        </p>

                    </div>

                    <i data-lucide="credit-card"></i>

                </div>

                <div class="vo-detail-body">

                    @if(!$canViewPayments)

                        <div class="vo-inline-notice">

                            <i data-lucide="lock-keyhole"></i>

                            <p>
                                You do not have permission
                                to view transaction details.
                            </p>

                        </div>

                    @else

                        @forelse($payments as $payment)

                            <div class="vo-payment-card">

                                <div class="vo-payment-heading">

                                    <div>

                                        <strong>

                                            {{ $payment->provider_label }}

                                        </strong>

                                        <span class="vo-secondary-text">

                                            Attempt {{ $payment->attempt_number }}
                                            · {{ $payment->channel_label }}

                                        </span>

                                    </div>

                                    <span class="vo-status vo-tone-{{ $statusTone($payment->status->value) }}">

                                        {{ $payment->status_label }}

                                    </span>

                                </div>

                                <div class="vo-info-row">

                                    <span>Reference</span>

                                    <strong class="vo-break-text">

                                        {{ $payment->reference }}

                                    </strong>

                                </div>

                                <div class="vo-info-row">

                                    <span>Expected amount</span>

                                    <strong>

                                        {{ $payment->amount_formatted }}

                                    </strong>

                                </div>

                                <div class="vo-info-row">

                                    <span>Received amount</span>

                                    <strong>

                                        {{ $payment->paid_formatted }}

                                    </strong>

                                </div>

                                <div class="vo-info-row">

                                    <span>Verified</span>

                                    <strong>

                                        {{ $payment->isVerified() ? 'Yes' : 'No' }}

                                    </strong>

                                </div>

                                <div class="vo-info-row">

                                    <span>Applied to order</span>

                                    <strong>

                                        {{ $payment->isApplied() ? 'Yes' : 'No' }}

                                    </strong>

                                </div>

                                <div class="vo-info-row">

                                    <span>Environment</span>

                                    <strong>

                                        {{ ucfirst($payment->environment) }}

                                    </strong>

                                </div>

                                @if($payment->isUnderReview())

                                    <div class="vo-inline-notice vo-notice-warning">

                                        <i data-lucide="alert-triangle"></i>

                                        <p>
                                            This transaction requires
                                            financial review.
                                        </p>

                                    </div>

                                @endif

                            </div>

                        @empty

                            <p class="vo-secondary-text">

                                No payment attempts recorded.

                            </p>

                        @endforelse

                    @endif

                </div>

            </section>


            {{-- ORDER ACTIVITY --}}

            <section class="vo-panel">

                <div class="vo-panel-header">

                    <div>

                        <h2>Order activity</h2>

                        <p>
                            Chronological history of order changes.
                        </p>

                    </div>

                    <i data-lucide="history"></i>

                </div>

                <div class="vo-detail-body">

                    <div class="vo-timeline">

                        @forelse($order->statusHistories as $history)

                            <div class="vo-timeline-entry">

                                <div class="vo-timeline-marker">

                                    <i data-lucide="check"></i>

                                </div>

                                <div class="vo-timeline-content">

                                    <div class="vo-timeline-heading">

                                        <strong>

                                            {{ ucfirst($history->status_type) }}
                                            — {{ $history->new_status_label }}

                                        </strong>

                                        <time>

                                            {{ $history->created_at?->format('d M Y, h:i A') }}

                                        </time>

                                    </div>

                                    @if($history->previous_status_label)

                                        <span class="vo-secondary-text">

                                            {{ $history->previous_status_label }}
                                            → {{ $history->new_status_label }}

                                        </span>

                                    @endif

                                    @if($history->customer_message)

                                        <p>

                                            {{ $history->customer_message }}

                                        </p>

                                    @endif

                                    @if($history->reason)

                                        <p class="vo-history-reason">

                                            Reason: {{ $history->reason }}

                                        </p>

                                    @endif

                                    <small>

                                        By {{ $history->actor_name
                                            ?? ucfirst($history->actor_type) }}

                                    </small>

                                </div>

                            </div>

                        @empty

                            <p class="vo-secondary-text">

                                No order activity recorded.

                            </p>

                        @endforelse

                    </div>

                </div>

            </section>

        </div>


        {{-- RIGHT SIDEBAR --}}

        <aside class="vo-detail-sidebar">

            {{-- FULFILLMENT MANAGEMENT --}}

            <section class="vo-panel">

                <div class="vo-panel-header">

                    <div>

                        <h2>Fulfillment</h2>

                        <p>Manage order preparation and delivery.</p>

                    </div>

                </div>

                <div class="vo-detail-body">

                    <div class="vo-current-status">

                        <span>Current status</span>

                        <strong>

                            {{ $order->fulfillment_status->label() }}

                        </strong>

                    </div>

                    @if(count($availableTransitions) > 0)

                        <form
                            method="POST"
                            action="{{ route(
                                'admin.orders.fulfillment.update',
                                $order
                            ) }}"
                            id="vo-fulfillment-form"
                            class="vo-fulfillment-form"
                            data-loader-message="Updating order fulfillment..."
                        >

                            @csrf
                            @method('PATCH')

                            <div class="vo-field">

                                <label for="vo-next-status">

                                    Next fulfillment status

                                </label>

                                <select
                                    name="fulfillment_status"
                                    id="vo-next-status"
                                    required
                                >

                                    <option value="">
                                        Select next status
                                    </option>

                                    @foreach($availableTransitions as $status)

                                        <option
                                            value="{{ $status->value }}"
                                            @selected(
                                                old('fulfillment_status')
                                                === $status->value
                                            )
                                        >

                                            {{ $status->label() }}

                                        </option>

                                    @endforeach

                                </select>

                            </div>

                            <div class="vo-field">

                                <label for="vo-reason">

                                    Reason or update note

                                </label>

                                <textarea
                                    name="reason"
                                    id="vo-reason"
                                    rows="4"
                                    maxlength="500"
                                    placeholder="Add relevant fulfillment information..."
                                >{{ old('reason') }}</textarea>

                                <small class="vo-secondary-text">

                                    Required for unsuccessful deliveries.

                                </small>

                            </div>

                            <button
                                type="submit"
                                class="vo-button vo-button-primary vo-full-width"
                            >

                                <i data-lucide="package-check"></i>

                                Update fulfillment

                            </button>

                        </form>

                    @else

                        <div class="vo-inline-notice">

                            <i data-lucide="info"></i>

                            <p>

                                @if(!$order->isPaid())

                                    Fulfillment is unavailable because
                                    this order is not fully paid or
                                    has a restricted payment state.

                                @elseif($order->isDelivered())

                                    This order has been delivered.

                                @else

                                    No further fulfillment transitions
                                    are currently available.

                                @endif

                            </p>

                        </div>

                    @endif

                </div>

            </section>


            {{-- ORDER CANCELLATION --}}

<section class="vo-panel vo-cancellation-panel">

    <div class="vo-panel-header">

        <div>

            <h2>Order Cancellation</h2>

            <p>Manage order cancellation requests.</p>

        </div>

        <i data-lucide="alert-triangle"
           class="vo-cancellation-icon"></i>

    </div>

    <div class="vo-cancellation-body">

        @if($order->status->value === 'cancelled')

            <div class="vo-cancellation-completed">

                <strong>Order cancelled</strong>

                <p>

                    {{ $order->cancelled_at?->format(
                        'd M Y, h:i A'
                    ) }}

                </p>

                <p>

                    {{ $order->cancellation_reason
                        ?? 'No reason recorded.' }}

                </p>

            </div>

        @elseif($canCancelOrder)

            <p class="vo-cancellation-description">

                Cancelling this unpaid order will release
                its reserved inventory and prevent further
                payment attempts.

            </p>

            <form
                action="{{ route(
                    'admin.orders.cancel',
                    $order
                ) }}"
                method="POST"
                id="vo-cancellation-form">

                @csrf

                @method('PATCH')

                <div class="vo-field">

                    <label for="cancellation_reason">

                        Cancellation reason

                    </label>

                    <textarea
                        name="cancellation_reason"
                        id="cancellation_reason"
                        rows="4"
                        maxlength="500"
                        required
                        placeholder="Enter cancellation reason..."
                    >{{ old('cancellation_reason') }}</textarea>

                    <span class="vo-character-count"
                          id="vo-cancellation-count">

                        0/500 characters

                    </span>

                    @error('cancellation_reason')

                        <span class="vo-cancellation-error">

                            {{ $message }}

                        </span>

                    @enderror

                </div>

                <label class="vo-cancellation-confirmation">

                    <input
                        type="checkbox"
                        name="confirm_cancellation"
                        id="confirm_cancellation"
                        value="1"
                        required>

                    <span>

                        I understand that this action
                        cannot be undone.

                    </span>

                </label>

                @error('confirm_cancellation')

                    <p class="vo-cancellation-error">

                        {{ $message }}

                    </p>

                @enderror

                @error('cancellation')

                    <p class="vo-cancellation-error">

                        {{ $message }}

                    </p>

                @enderror

                <button
                    type="submit"
                    id="vo-cancel-order-button"
                    class="vo-button vo-button-danger">

                    <i data-lucide="x-circle"></i>

                    Cancel Order

                </button>

            </form>

        @else

            <div class="vo-cancellation-unavailable">

                <i data-lucide="shield-alert"></i>

                <p>

                    This order is not eligible for direct
                    unpaid cancellation.

                    Orders with payment attempts require
                    reconciliation. Paid orders require
                    the appropriate refund or return process.

                </p>

            </div>

        @endif

    </div>

</section>


            {{-- CUSTOMER INFORMATION --}}

            <section class="vo-panel">

                <div class="vo-panel-header">

                    <h2>Customer</h2>

                    <i data-lucide="user-round"></i>

                </div>

                <div class="vo-detail-body">

                    <div class="vo-customer-profile">

                        <div class="vo-profile-avatar">

                            {{ mb_strtoupper(mb_substr(
                                $order->user?->name
                                ?? $order->shippingAddress?->recipient_name
                                ?? 'C',
                                0,
                                1
                            )) }}

                        </div>

                        <strong>

                            {{ $order->user?->name
                                ?? $order->shippingAddress?->recipient_name
                                ?? 'Unavailable customer' }}

                        </strong>

                        <span class="vo-secondary-text vo-break-text">

                            {{ $order->user?->email ?? '—' }}

                        </span>

                    </div>

                    <div class="vo-info-row">

                        <span>Phone</span>

                        <strong>

                            {{ $order->shippingAddress?->phone ?? '—' }}

                        </strong>

                    </div>

                </div>

            </section>


            {{-- SHIPPING ADDRESS --}}

            <section class="vo-panel">

                <div class="vo-panel-header">

                    <h2>Shipping address</h2>

                    <i data-lucide="map-pin"></i>

                </div>

                <div class="vo-detail-body">

                    @if($order->shippingAddress)

                        <address class="vo-address">

                            @foreach($order->shippingAddress->address_lines as $line)

                                <span>{{ $line }}</span>

                            @endforeach

                        </address>

                    @else

                        <p class="vo-secondary-text">

                            No shipping address available.

                        </p>

                    @endif

                    <div class="vo-info-row">

                        <span>Shipping fee</span>

                        <strong>

                            {{ $order->shipping_fee_formatted }}

                        </strong>

                    </div>

                    @if($order->delivery_days_min !== null
                        && $order->delivery_days_max !== null)

                        <div class="vo-info-row">

                            <span>Estimated delivery</span>

                            <strong>

                                {{ $order->delivery_days_min }}
                                – {{ $order->delivery_days_max }} days

                            </strong>

                        </div>

                    @endif

                </div>

            </section>


            {{-- BILLING ADDRESS --}}

            <section class="vo-panel">

                <div class="vo-panel-header">

                    <h2>Billing address</h2>

                    <i data-lucide="receipt"></i>

                </div>

                <div class="vo-detail-body">

                    @if($order->billingAddress)

                        <address class="vo-address">

                            @foreach($order->billingAddress->address_lines as $line)

                                <span>{{ $line }}</span>

                            @endforeach

                        </address>

                    @else

                        <p class="vo-secondary-text">

                            No separate billing address recorded.

                        </p>

                    @endif

                </div>

            </section>


            {{-- INVENTORY INFORMATION --}}

            <section class="vo-panel">

                <div class="vo-panel-header">

                    <h2>Inventory</h2>

                    <i data-lucide="boxes"></i>

                </div>

                <div class="vo-detail-body">

                    @forelse($order->inventoryReservations as $reservation)

                        <div class="vo-info-row">

                            <span>

                                {{ $reservation->quantity }} units

                            </span>

                            <strong>

                                {{ \Illuminate\Support\Str::headline(
                                    $reservation->status->value
                                ) }}

                            </strong>

                        </div>

                    @empty

                        <p class="vo-secondary-text">

                            No inventory reservations recorded.

                        </p>

                    @endforelse

                </div>

            </section>

        </aside>

    </div>


    <div class="vo-security-note">

        <i data-lucide="shield-check"></i>

        <div>

            <strong>Secure order management</strong>

            <p>

                Fulfillment changes are validated on the server
                and recorded in the order activity history.
                Payment confirmation remains controlled by
                the payment verification system.

            </p>

        </div>

    </div>

</div>

@endsection

@push('scripts')

    <script src="{{ asset('js/admin-orders.js') }}"></script>

@endpush