@extends('admin.layout')

@section('title', 'Shipping & Delivery')
@section('breadcrumb', 'Shipping Management')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/admin-shipping.css') }}">
@endpush

@push('scripts')
    <script src="{{ asset('js/admin-shipping.js') }}" defer></script>
@endpush

@section('content')

@php

    $statCards = [

        [
            'label' => 'Awaiting dispatch',
            'value' => $stats['awaiting_dispatch'],
            'icon' => 'package',
            'tone' => 'amber',
            'description' => 'Ready for courier collection',
        ],

        [
            'label' => 'In transit',
            'value' => $stats['in_transit'],
            'icon' => 'truck',
            'tone' => 'blue',
            'description' => 'Currently being delivered',
        ],

        [
            'label' => 'Delivered',
            'value' => $stats['delivered'],
            'icon' => 'package-check',
            'tone' => 'green',
            'description' => 'Successfully delivered orders',
        ],

        [
            'label' => 'Failed deliveries',
            'value' => $stats['failed'],
            'icon' => 'circle-alert',
            'tone' => 'red',
            'description' => 'Requires administrator attention',
        ],

        [
            'label' => 'Active zones',
            'value' => $stats['active_zones'],
            'icon' => 'map-pin',
            'tone' => 'neutral',
            'description' => 'Configured delivery regions',
        ],

        [
            'label' => 'Active delivery rates',
            'value' => $stats['active_rates'],
            'icon' => 'banknote',
            'tone' => 'neutral',
            'description' => 'Available shipping methods',
        ],

    ];

    $statusTone = fn ($status) => match ($status) {

        'delivered' => 'green',

        'delivery_failed' => 'red',

        'shipped', 'out_for_delivery' => 'blue',

        'awaiting_dispatch', 'packed' => 'amber',

        default => 'neutral',

    };

@endphp

<div class="vs-page">

    {{-- Page Header --}}

    <div class="vs-page-header">

        <div>

            <span class="vs-eyebrow">
                COMMERCE / SHIPPING
            </span>

            <h1>Shipping & Delivery</h1>

            <p>
                Manage delivery operations, courier assignments
                and shipment progress.
            </p>

        </div>

        <div class="vs-header-actions">

            <a href="{{ route('admin.shipping.index', array_filter($filters)) }}"
               class="vs-button vs-button-secondary">

                <i data-lucide="refresh-cw"></i>
                Refresh

            </a>

            <a href="{{ route('admin.shipping.zones') }}"
               class="vs-button vs-button-primary">

                <i data-lucide="settings"></i>
                Zones & Rates

            </a>

        </div>

    </div>

    {{-- Navigation --}}

    <nav class="vs-navigation">

        <a href="{{ route('admin.shipping.index') }}"
           class="vs-nav-active">

            <i data-lucide="truck"></i>
            Shipments

        </a>

        <a href="{{ route('admin.shipping.zones') }}">

            <i data-lucide="map-pin"></i>
            Zones & Rates

        </a>

    </nav>

    {{-- Statistics --}}

    <div class="vs-stats-grid">

        @foreach($statCards as $stat)

            <article class="vs-stat-card">

                <div class="vs-stat-header">

                    <span>{{ $stat['label'] }}</span>

                    <div class="vs-stat-icon vs-{{ $stat['tone'] }}">

                        <i data-lucide="{{ $stat['icon'] }}"></i>

                    </div>

                </div>

                <strong class="vs-stat-value">

                    {{ number_format($stat['value']) }}

                </strong>

                <p>{{ $stat['description'] }}</p>

            </article>

        @endforeach

    </div>

    {{-- Current Shipping Mode --}}

    <section class="vs-panel vs-delivery-mode-banner">

        <div class="vs-mode-identity">

            <div class="vs-zone-icon">

                <i data-lucide="settings-2"></i>

            </div>

            <div>

                <div class="vs-zone-title">

                    <h3>Current delivery mode</h3>

                    <span class="vs-badge {{ $shippingSettings['automatic_shipping_enabled'] ? 'vs-green' : 'vs-amber' }}">

                        {{ $shippingSettings['automatic_shipping_enabled']
                            ? 'Automatic'
                            : 'Manual' }}

                    </span>

                </div>

                <p>

                    {{ $shippingSettings['automatic_shipping_enabled']
                        ? 'Delivery charges are calculated during checkout.'
                        : 'Delivery charges are arranged separately after checkout.' }}

                </p>

            </div>

        </div>

        <a href="{{ route('admin.shipping.zones') }}"
           class="vs-button vs-button-secondary">

            Configure delivery
            <i data-lucide="arrow-up-right"></i>

        </a>

    </section>

    {{-- Shipment Management --}}

    <section class="vs-panel">

        <div class="vs-panel-header">

            <div>

                <h2>Shipment management</h2>

                <p>
                    {{ $shipments->total() }} matching shipments
                </p>

            </div>

        </div>

        {{-- Filters --}}

        <form method="GET"
              action="{{ route('admin.shipping.index') }}"
              class="vs-panel-body vs-filter-form">

            <div class="vs-field">

                <label for="shipment-search">
                    Search shipments
                </label>

                <input type="search"
                       id="shipment-search"
                       name="search"
                       maxlength="150"
                       value="{{ $filters['search'] ?? '' }}"
                       placeholder="Order number, customer, courier or tracking">

            </div>

            <div class="vs-field">

                <label for="shipment-status">
                    Delivery status
                </label>

                <select id="shipment-status"
                        name="fulfillment_status">

                    <option value="">All statuses</option>

                    @foreach($fulfillmentStatuses as $status)

                        <option value="{{ $status->value }}"
                            @selected(($filters['fulfillment_status'] ?? '') === $status->value)>

                            {{ $status->label() }}

                        </option>

                    @endforeach

                </select>

            </div>

            <div class="vs-filter-actions">

                <button type="submit"
                        class="vs-button vs-button-primary">

                    <i data-lucide="search"></i>
                    Search

                </button>

                <a href="{{ route('admin.shipping.index') }}"
                   class="vs-button vs-button-secondary">

                    Clear

                </a>

            </div>

        </form>

        {{-- Shipments Table --}}

        <div class="vs-shipment-table-wrapper">

            <table class="vs-table vs-shipment-table">

                <thead>

                    <tr>

                        <th>Order</th>

                        <th>Customer</th>

                        <th>Destination</th>

                        <th>Delivery method</th>

                        <th>Courier / Tracking</th>

                        <th>Delivery status</th>

                        <th>Action</th>

                    </tr>

                </thead>

                <tbody>

                    @forelse($shipments as $shipment)

                        <tr>

                            <td>

                                <a href="{{ route('admin.shipping.shipments.show', $shipment) }}"
                                   class="vs-order-link">

                                    {{ $shipment->order_number }}

                                </a>

                                <span class="vs-secondary-text">

                                    {{ $shipment->created_at->format('d M Y') }}

                                </span>

                            </td>

                            <td>

                                <strong>
                                    {{ $shipment->customer_name }}
                                </strong>

                                <span class="vs-secondary-text">

                                    {{ $shipment->item_count }}
                                    {{ $shipment->item_count === 1 ? 'item' : 'items' }}

                                </span>

                            </td>

                            <td>

                                @if($shipment->shippingAddress)

                                    <strong>

                                        {{ collect([
                                            $shipment->shippingAddress->city,
                                            $shipment->shippingAddress->state
                                        ])->filter()->unique()->implode(', ') ?: 'Not specified' }}

                                    </strong>

                                    <span class="vs-secondary-text">

                                        {{ $shipment->shippingAddress->country_name
                                            ?: $shipment->shippingAddress->country_code }}

                                    </span>

                                @else

                                    <span class="vs-secondary-text">
                                        No shipping address
                                    </span>

                                @endif

                            </td>

                            <td>

                                <strong>

                                    {{ $shipment->shipping_method ?: 'Manual delivery' }}

                                </strong>

                                <span class="vs-secondary-text">

                                    {{ $shipment->shipping_fee_formatted }}

                                </span>

                            </td>

                            <td>

                                <strong>

                                    {{ $shipment->courier_name ?: 'Not assigned' }}

                                </strong>

                                <span class="vs-secondary-text">

                                    {{ $shipment->tracking_number ?: 'No tracking number' }}

                                </span>

                            </td>

                            <td>

                                <span class="vs-badge vs-{{ $statusTone($shipment->fulfillment_status->value) }}">

                                    {{ $shipment->fulfillment_status->label() }}

                                </span>

                            </td>

                            <td>

                                <a href="{{ route('admin.shipping.shipments.show', $shipment) }}"
                                   class="vs-button vs-button-small vs-button-secondary">

                                    Manage

                                    <i data-lucide="arrow-up-right"></i>

                                </a>

                            </td>

                        </tr>

                    @empty

                        <tr>

                            <td colspan="7">

                                <div class="vs-empty">

                                    <i data-lucide="truck"></i>

                                    <h3>No shipments found</h3>

                                    <p>
                                        Orders will appear here once
                                        they enter the preparation stage.
                                    </p>

                                </div>

                            </td>

                        </tr>

                    @endforelse

                </tbody>

            </table>

        </div>

        @if($shipments->hasPages())

            <div class="vs-panel-body vs-pagination">

                {{ $shipments->links() }}

            </div>

        @endif

    </section>

    <div class="vs-notice">

        <i data-lucide="shield-check"></i>

        <p>
            Shipment updates are recorded in the administrator
            activity log. Delivery operations do not deduct
            inventory a second time.
        </p>

    </div>

</div>

@endsection