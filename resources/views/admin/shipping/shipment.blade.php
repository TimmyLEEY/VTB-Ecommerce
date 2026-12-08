@extends('admin.layout')

@section('title', 'Shipment ' . $order->order_number)
@section('breadcrumb', 'Shipment Details')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/admin-shipping.css') }}">
@endpush

@push('scripts')
    <script src="{{ asset('js/admin-shipping.js') }}" defer></script>
@endpush

@section('content')

@php

    $currentStatus = $order->fulfillment_status->value;

    $statusTone = match ($currentStatus) {

        'delivered' => 'green',

        'delivery_failed' => 'red',

        'shipped', 'out_for_delivery' => 'blue',

        'packed', 'awaiting_dispatch' => 'amber',

        default => 'neutral',

    };

    $deliveryStages = [

        [
            'status' => 'preparing',
            'label' => 'Preparing',
            'icon' => 'package-open',
        ],

        [
            'status' => 'packed',
            'label' => 'Packed',
            'icon' => 'package',
        ],

        [
            'status' => 'awaiting_dispatch',
            'label' => 'Ready for dispatch',
            'icon' => 'clipboard-check',
        ],

        [
            'status' => 'shipped',
            'label' => 'Shipped',
            'icon' => 'truck',
        ],

        [
            'status' => 'out_for_delivery',
            'label' => 'Out for delivery',
            'icon' => 'map-pin',
        ],

        [
            'status' => 'delivered',
            'label' => 'Delivered',
            'icon' => 'check-circle',
        ],

    ];

    $stageIndex = array_search(
        $currentStatus,
        array_column($deliveryStages, 'status'),
        true
    );

    $safeTrackingUrl = null;

    if ($order->tracking_url) {

        $parts = parse_url($order->tracking_url);

        if (
            $parts
            && strtolower($parts['scheme'] ?? '') === 'https'
            && !empty($parts['host'])
            && !isset($parts['user'])
            && !isset($parts['pass'])
        ) {

            $safeTrackingUrl = $order->tracking_url;

        }

    }

@endphp

<div class="vs-page">

    {{-- Header --}}

    <div class="vs-page-header">

        <div>

            <a href="{{ route('admin.shipping.index') }}"
               class="vs-back-link">

                <i data-lucide="arrow-left"></i>
                Back to shipments

            </a>

            <span class="vs-eyebrow">
                SHIPMENT DETAILS
            </span>

            <h1>{{ $order->order_number }}</h1>

            <p>

                Order placed on
                {{ $order->created_at->format('d M Y, h:i A') }}

            </p>

        </div>

        <div class="vs-header-actions">

            <span class="vs-badge vs-{{ $statusTone }}">

                {{ $order->fulfillment_status->label() }}

            </span>

            @if($canManageOrders)

                <a href="{{ route('admin.orders.show', $order) }}"
                   class="vs-button vs-button-secondary">

                    View order

                    <i data-lucide="arrow-up-right"></i>

                </a>

            @endif

        </div>

    </div>

    {{-- Delivery Progress --}}

    <section class="vs-panel">

        <div class="vs-panel-header">

            <div>

                <h2>Delivery progress</h2>

                <p>
                    Track the current stage of this shipment.
                </p>

            </div>

        </div>

        <div class="vs-panel-body">

            @if($currentStatus === 'delivery_failed')

                <div class="vs-delivery-alert">

                    <i data-lucide="circle-alert"></i>

                    <div>

                        <strong>Delivery unsuccessful</strong>

                        <p>
                            Review the delivery history and arrange
                            another delivery attempt.
                        </p>

                    </div>

                </div>

            @else

                <div class="vs-progress-track">

                    @foreach($deliveryStages as $index => $stage)

                        @php

                            $completed = $stageIndex !== false
                                && $index < $stageIndex;

                            $current = $stageIndex !== false
                                && $index === $stageIndex;

                        @endphp

                        <div class="vs-progress-step
                            {{ $completed ? 'vs-step-completed' : '' }}
                            {{ $current ? 'vs-step-current' : '' }}">

                            <div class="vs-step-icon">

                                <i data-lucide="{{ $completed ? 'check' : $stage['icon'] }}"></i>

                            </div>

                            <strong>{{ $stage['label'] }}</strong>

                            <span>

                                {{ $completed
                                    ? 'Completed'
                                    : ($current ? 'Current stage' : 'Pending') }}

                            </span>

                        </div>

                    @endforeach

                </div>

            @endif

        </div>

    </section>

    {{-- Main Content --}}

    <div class="vs-detail-grid">

        <div class="vs-detail-column">

            {{-- Courier Information --}}

            <section class="vs-panel">

                <div class="vs-panel-header">

                    <div>

                        <h2>Courier & Tracking</h2>

                        <p>
                            Assign the delivery partner responsible
                            for this shipment.
                        </p>

                    </div>

                    <span class="vs-badge {{ $order->courier_name ? 'vs-green' : 'vs-amber' }}">

                        {{ $order->courier_name ? 'Assigned' : 'Not assigned' }}

                    </span>

                </div>

                <div class="vs-panel-body">

                    @if($canEditTracking)

                        <form method="POST"
                              action="{{ route('admin.shipping.shipments.tracking.update', $order) }}"
                              class="vs-form">

                            @csrf
                            @method('PATCH')

                            <div class="vs-field">

                                <label for="courier_name">
                                    Delivery partner
                                </label>

                                <input type="text"
                                       id="courier_name"
                                       name="courier_name"
                                       maxlength="150"
                                       value="{{ old('courier_name', $order->courier_name) }}"
                                       placeholder="e.g. DHL or local dispatch rider"
                                       required>

                            </div>

                            <div class="vs-field">

                                <label for="tracking_number">
                                    Tracking number — optional
                                </label>

                                <input type="text"
                                       id="tracking_number"
                                       name="tracking_number"
                                       maxlength="150"
                                       value="{{ old('tracking_number', $order->tracking_number) }}"
                                       placeholder="Enter shipment tracking number">

                            </div>

                            <div class="vs-field">

                                <label for="tracking_url">
                                    Tracking URL — optional
                                </label>

                                <input type="url"
                                       id="tracking_url"
                                       name="tracking_url"
                                       maxlength="2048"
                                       value="{{ old('tracking_url', $order->tracking_url) }}"
                                       placeholder="https://">

                                <small>
                                    Use the courier's official HTTPS tracking page.
                                    A tracking number is required when adding a URL.
                                </small>

                            </div>

                            <div class="vs-form-actions">

                                <button type="submit"
                                        class="vs-button vs-button-primary">

                                    <i data-lucide="save"></i>

                                    Save tracking information

                                </button>

                            </div>

                        </form>

                    @else

                        <div class="vs-information-list">

                            <div>

                                <span>Delivery partner</span>

                                <strong>
                                    {{ $order->courier_name ?: 'Not assigned' }}
                                </strong>

                            </div>

                            <div>

                                <span>Tracking number</span>

                                <strong>
                                    {{ $order->tracking_number ?: 'Not available' }}
                                </strong>

                            </div>

                        </div>

                        <div class="vs-notice">

                            <i data-lucide="lock"></i>

                            <p>
                                Tracking information cannot be modified
                                in the current order state.
                            </p>

                        </div>

                    @endif

                    @if($safeTrackingUrl)

                        <a href="{{ $safeTrackingUrl }}"
                           target="_blank"
                           rel="noopener noreferrer"
                           class="vs-button vs-button-secondary vs-tracking-link">

                            <i data-lucide="external-link"></i>

                            Open courier tracking website

                        </a>

                    @endif

                </div>

            </section>

            {{-- Shipment Items --}}

            <section class="vs-panel">

                <div class="vs-panel-header">

                    <div>

                        <h2>Shipment contents</h2>

                        <p>
                            {{ $order->item_count }} items in this order
                        </p>

                    </div>

                </div>

                <div class="vs-panel-body vs-shipment-items">

                    @foreach($order->items as $item)

                        <article class="vs-shipment-item">

                            <div class="vs-item-image">

                                @if($item->image_url)

                                    <img src="{{ $item->image_url }}"
                                         alt="{{ $item->product_name }}"
                                         loading="lazy">

                                @else

                                    <i data-lucide="package"></i>

                                @endif

                            </div>

                            <div class="vs-item-information">

                                <strong>{{ $item->product_name }}</strong>

                                <span>

                                    {{ $item->variant_description ?: 'Standard variant' }}

                                </span>

                                <small>

                                    SKU: {{ $item->sku ?: 'N/A' }}

                                </small>

                            </div>

                            <span class="vs-item-quantity">

                                Qty: {{ $item->quantity }}

                            </span>

                        </article>

                    @endforeach

                </div>

            </section>

            {{-- Shipment History --}}

            <section class="vs-panel">

                <div class="vs-panel-header">

                    <div>

                        <h2>Delivery history</h2>

                        <p>
                            Recorded fulfillment and shipment activity.
                        </p>

                    </div>

                </div>

                <div class="vs-panel-body">

                    <div class="vs-timeline">

                        @forelse($shipmentHistory->reverse() as $history)

                            <article class="vs-timeline-event">

                                <div class="vs-timeline-dot"></div>

                                <div class="vs-timeline-content">

                                    <div class="vs-timeline-heading">

                                        <strong>

                                            {{ $history->new_status_label }}

                                        </strong>

                                        <time>

                                            {{ $history->created_at->format('d M Y, h:i A') }}

                                        </time>

                                    </div>

                                    @if($history->customer_message)

                                        <p>
                                            {{ $history->customer_message }}
                                        </p>

                                    @endif

                                    @if($history->reason)

                                        <div class="vs-history-reason">

                                            {{ $history->reason }}

                                        </div>

                                    @endif

                                    <small>

                                        Updated by
                                        {{ $history->actor_name ?: ucfirst($history->actor_type) }}

                                    </small>

                                </div>

                            </article>

                        @empty

                            <div class="vs-empty">

                                <i data-lucide="history"></i>

                                <p>No delivery history available.</p>

                            </div>

                        @endforelse

                    </div>

                </div>

            </section>

        </div>

        {{-- Right Sidebar --}}

        <div class="vs-detail-column">

            {{-- Update Status --}}

            <section class="vs-panel">

                <div class="vs-panel-header">

                    <div>

                        <h2>Update delivery status</h2>

                        <p>Manage the next delivery stage.</p>

                    </div>

                </div>

                <div class="vs-panel-body">

                    @if(count($availableTransitions) > 0)

                        <form method="POST"
                              action="{{ route('admin.shipping.shipments.status.update', $order) }}"
                              class="vs-form vs-status-form"
                              data-confirm="Confirm this shipment status update?">

                            @csrf
                            @method('PATCH')

                            <div class="vs-field">

                                <label for="fulfillment_status">
                                    Next delivery status
                                </label>

                                <select id="fulfillment_status"
                                        name="fulfillment_status"
                                        required>

                                    <option value="">
                                        Select next status
                                    </option>

                                    @foreach($availableTransitions as $status)

                                        <option value="{{ $status->value }}"
                                            @selected(old('fulfillment_status') === $status->value)>

                                            {{ $status->label() }}

                                        </option>

                                    @endforeach

                                </select>

                            </div>

                            <div class="vs-field">

                                <label for="shipment_reason">
                                    Reason / Delivery note
                                </label>

                                <textarea id="shipment_reason"
                                          name="reason"
                                          maxlength="500"
                                          rows="4"
                                          placeholder="Add a delivery note">{{ old('reason') }}</textarea>

                                <small class="vs-reason-help">

                                    A reason is required for unsuccessful deliveries.

                                </small>

                            </div>

                            @if(!$order->courier_name)

                                <div class="vs-notice">

                                    <i data-lucide="info"></i>

                                    <p>
                                        Assign a delivery partner before
                                        marking the order as shipped.
                                    </p>

                                </div>

                            @endif

                            <button type="submit"
                                    class="vs-button vs-button-primary vs-button-block">

                                <i data-lucide="refresh-cw"></i>

                                Update delivery status

                            </button>

                        </form>

                    @else

                        <div class="vs-empty">

                            <i data-lucide="{{ $order->isDelivered() ? 'package-check' : 'lock' }}"></i>

                            <h4>

                                {{ $order->isDelivered()
                                    ? 'Delivery completed'
                                    : 'No delivery updates available' }}

                            </h4>

                            <p>

                                {{ $order->isDelivered()
                                    ? 'This shipment has been successfully delivered.'
                                    : 'The current order state does not permit further shipment updates.' }}

                            </p>

                        </div>

                    @endif

                </div>

            </section>

            {{-- Customer Details --}}

            <section class="vs-panel">

                <div class="vs-panel-header">

                    <div>

                        <h2>Customer information</h2>

                        <p>Original order contact details.</p>

                    </div>

                </div>

                <div class="vs-panel-body vs-information-list">

                    <div>

                        <span>Customer name</span>

                        <strong>{{ $order->customer_name }}</strong>

                    </div>

                    <div>

                        <span>Email address</span>

                        <strong>{{ $order->customer_email }}</strong>

                    </div>

                    <div>

                        <span>Phone number</span>

                        <strong>

                            {{ $order->customer_phone ?: 'Not provided' }}

                        </strong>

                    </div>

                </div>

            </section>

            {{-- Shipping Address --}}

            <section class="vs-panel">

                <div class="vs-panel-header">

                    <div>

                        <h2>Delivery address</h2>

                        <p>Destination for this shipment.</p>

                    </div>

                    <i data-lucide="map-pin"></i>

                </div>

                <div class="vs-panel-body">

                    @if($order->shippingAddress)

                        <address class="vs-address">

                            @foreach($order->shippingAddress->address_lines as $line)

                                <span>{{ $line }}</span>

                            @endforeach

                        </address>

                    @else

                        <p class="vs-secondary-text">
                            No delivery address available.
                        </p>

                    @endif

                </div>

            </section>

            {{-- Delivery Information --}}

            <section class="vs-panel">

                <div class="vs-panel-header">

                    <div>

                        <h2>Delivery information</h2>

                        <p>Original checkout delivery details.</p>

                    </div>

                </div>

                <div class="vs-panel-body vs-information-list">

                    <div>

                        <span>Shipping mode</span>

                        <strong>

                            {{ $order->usesManualDelivery()
                                ? 'Manual delivery'
                                : 'Automatic delivery' }}

                        </strong>

                    </div>

                    <div>

                        <span>Shipping zone</span>

                        <strong>

                            {{ $order->shipping_zone_name ?: 'Not specified' }}

                        </strong>

                    </div>

                    <div>

                        <span>Delivery method</span>

                        <strong>

                            {{ $order->shipping_method ?: 'Manual arrangement' }}

                        </strong>

                    </div>

                    <div>

                        <span>Delivery charge</span>

                        <strong>

                            {{ $order->shipping_fee_formatted }}

                        </strong>

                    </div>

                    <div>

                        <span>Estimated delivery</span>

                        <strong>

                            @if($order->delivery_days_min !== null && $order->delivery_days_max !== null)

                                {{ $order->delivery_days_min }}–{{ $order->delivery_days_max }} days

                            @else

                                Not specified

                            @endif

                        </strong>

                    </div>

                    <div>

                        <span>Dispatch date</span>

                        <strong>

                            {{ $order->shipped_at?->format('d M Y, h:i A') ?: 'Not dispatched' }}

                        </strong>

                    </div>

                    <div>

                        <span>Delivery date</span>

                        <strong>

                            {{ $order->delivered_at?->format('d M Y, h:i A') ?: 'Not delivered' }}

                        </strong>

                    </div>

                </div>

            </section>

        </div>

    </div>

    <div class="vs-notice">

        <i data-lucide="shield-check"></i>

        <p>
            Shipment operations are permission-controlled.
            Delivery information is maintained independently
            of payment processing and inventory adjustments.
        </p>

    </div>

</div>

@endsection