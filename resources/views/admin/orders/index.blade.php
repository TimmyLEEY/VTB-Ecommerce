@extends('admin.layout')

@section('title', 'Orders')
@section('breadcrumb', 'Order Management')

@push('styles')
    <link rel="stylesheet"
          href="{{ asset('css/admin-orders.css') }}">
@endpush

@section('content')

<div class="vo-page">

    {{-- PAGE HEADER --}}

    <div class="vo-page-header">

        <div>
            <span class="vo-eyebrow">
                COMMERCE / ORDERS
            </span>

            <h1>Order management</h1>

            <p>
                Monitor customer orders, payments
                and fulfillment from one workspace.
            </p>
        </div>

        <a href="{{ route('admin.orders.index') }}"
           class="vo-button vo-button-secondary">

            <i data-lucide="refresh-cw"></i>

            Refresh orders

        </a>

        <a href="{{ route(
        'admin.orders.export',
        array_filter(
            $filters,
            static fn ($value) =>
                $value !== null && $value !== ''
        )
    ) }}"
    class="vo-button vo-button-secondary">

    <i data-lucide="download"></i>

    Export CSV

</a>

    </div>


    {{-- ORDER STATISTICS --}}

    @php

        $cards = [

            [
                'label' => 'Total orders',
                'value' => $stats->total_orders,
                'icon' => 'shopping-bag',
                'tone' => 'neutral',
                'description' => 'All customer orders',
                'filters' => [],
            ],

            [
                'label' => 'Awaiting payment',
                'value' => $stats->awaiting_payment,
                'icon' => 'clock-3',
                'tone' => 'amber',
                'description' => 'Orders awaiting payment',
                'filters' => [
                    'status' => 'awaiting_payment',
                ],
            ],

            [
                'label' => 'Paid orders',
                'value' => $stats->paid_orders,
                'icon' => 'credit-card',
                'tone' => 'green',
                'description' => 'Successfully paid orders',
                'filters' => [
                    'payment_status' => 'paid',
                ],
            ],

            [
                'label' => 'Processing',
                'value' => $stats->processing_orders,
                'icon' => 'package',
                'tone' => 'blue',
                'description' => 'Orders being processed',
                'filters' => [
                    'status' => 'processing',
                ],
            ],

            [
                'label' => 'Delivered',
                'value' => $stats->delivered_orders,
                'icon' => 'package-check',
                'tone' => 'green',
                'description' => 'Successfully delivered',
                'filters' => [
                    'fulfillment_status' => 'delivered',
                ],
            ],

            [
                'label' => 'Payment review',
                'value' => $stats->review_orders,
                'icon' => 'shield-alert',
                'tone' => 'red',
                'description' => 'Requires financial review',
                'filters' => [
                    'payment_status' => 'review_required',
                ],
            ],

        ];

    @endphp

    <div class="vo-stats-grid">

        @foreach($cards as $card)

            <a href="{{ route('admin.orders.index', $card['filters']) }}"
               class="vo-stat-card">

                <div class="vo-stat-top">

                    <span>{{ $card['label'] }}</span>

                    <div class="vo-stat-icon vo-tone-{{ $card['tone'] }}">

                        <i data-lucide="{{ $card['icon'] }}"></i>

                    </div>

                </div>

                <strong class="vo-stat-value">

                    {{ number_format((int) $card['value']) }}

                </strong>

                <small>{{ $card['description'] }}</small>

            </a>

        @endforeach

    </div>


    {{-- ORDERS PANEL --}}

    <section class="vo-panel">

        <div class="vo-panel-header">

            <div>

                <h2>Customer orders</h2>

                <p>
                    View and manage all orders placed
                    through the VTB storefront.
                </p>

            </div>

            <span class="vo-result-count">

                {{ number_format($orders->total()) }}
                {{ $orders->total() === 1 ? 'order' : 'orders' }}

            </span>

        </div>


        {{-- FILTERS --}}

        <form method="GET"
              action="{{ route('admin.orders.index') }}"
              class="vo-filter-form"
              id="vo-filter-form">

            <div class="vo-filter-grid">

                <div class="vo-field vo-search-field">

                    <label for="vo-search">
                        Search orders
                    </label>

                    <div class="vo-search-input">

                        <i data-lucide="search"></i>

                        <input
                            type="search"
                            name="search"
                            id="vo-search"
                            maxlength="150"
                            value="{{ $filters['search'] ?? '' }}"
                            placeholder="Order number, name or email"
                        >

                    </div>

                </div>


                <div class="vo-field">

                    <label for="vo-status">
                        Order status
                    </label>

                    <select name="status"
                            id="vo-status">

                        <option value="">
                            All orders
                        </option>

                        @foreach($orderStatuses as $status)

                            <option
                                value="{{ $status->value }}"
                                @selected(
                                    ($filters['status'] ?? '') ===
                                    $status->value
                                )
                            >
                                {{ $status->label() }}
                            </option>

                        @endforeach

                    </select>

                </div>


                <div class="vo-field">

                    <label for="vo-payment">
                        Payment status
                    </label>

                    <select name="payment_status"
                            id="vo-payment">

                        <option value="">
                            All payments
                        </option>

                        @foreach($paymentStatuses as $status)

                            <option
                                value="{{ $status->value }}"
                                @selected(
                                    ($filters['payment_status'] ?? '') ===
                                    $status->value
                                )
                            >
                                {{ $status->label() }}
                            </option>

                        @endforeach

                    </select>

                </div>


                <div class="vo-field">

                    <label for="vo-fulfillment">
                        Fulfillment
                    </label>

                    <select name="fulfillment_status"
                            id="vo-fulfillment">

                        <option value="">
                            All fulfillment statuses
                        </option>

                        @foreach($fulfillmentStatuses as $status)

                            <option
                                value="{{ $status->value }}"
                                @selected(
                                    ($filters['fulfillment_status'] ?? '') ===
                                    $status->value
                                )
                            >
                                {{ $status->label() }}
                            </option>

                        @endforeach

                    </select>

                </div>


                <div class="vo-field">

                    <label for="vo-date-from">
                        From date
                    </label>

                    <input
                        type="date"
                        name="date_from"
                        id="vo-date-from"
                        value="{{ $filters['date_from'] ?? '' }}"
                    >

                </div>


                <div class="vo-field">

                    <label for="vo-date-to">
                        To date
                    </label>

                    <input
                        type="date"
                        name="date_to"
                        id="vo-date-to"
                        value="{{ $filters['date_to'] ?? '' }}"
                    >

                </div>

            </div>


            <div class="vo-filter-actions">

                <button type="submit"
                        class="vo-button vo-button-primary">

                    <i data-lucide="list-filter"></i>

                    Apply filters

                </button>

                <a href="{{ route('admin.orders.index') }}"
                   class="vo-button vo-button-secondary">

                    Clear filters

                </a>

            </div>

        </form>


        {{-- STATUS COLOURS --}}

        @php

            $statusTone = static function (string $status): string {

                return match ($status) {

                    'paid',
                    'confirmed',
                    'completed',
                    'delivered' => 'green',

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


        {{-- ORDER TABLE --}}

        <div class="vo-table-wrapper">

            <table class="vo-table">

                <thead>

                    <tr>
                        <th>Order</th>
                        <th>Customer</th>
                        <th>Items</th>
                        <th>Total</th>
                        <th>Order status</th>
                        <th>Payment</th>
                        <th>Fulfillment</th>
                        <th>Action</th>
                    </tr>

                </thead>

                <tbody>

                    @forelse($orders as $order)

                        <tr>

                            <td>

                                <a class="vo-order-number"
                                   href="{{ route('admin.orders.show', $order) }}">

                                    {{ $order->order_number }}

                                </a>

                                <span class="vo-secondary-text">

                                    {{ $order->created_at?->format('d M Y') }}

                                </span>

                                <span class="vo-secondary-text">

                                    {{ $order->created_at?->format('h:i A') }}

                                </span>

                            </td>


                            <td>

                                <div class="vo-customer">

                                    <div class="vo-customer-avatar">

                                        {{ mb_strtoupper(
                                            mb_substr(
                                                $order->user?->name
                                                ?? $order->shippingAddress?->recipient_name
                                                ?? 'C',
                                                0,
                                                1
                                            )
                                        ) }}

                                    </div>

                                    <div class="vo-customer-info">

                                        <strong>

                                            {{ $order->user?->name
                                                ?? $order->shippingAddress?->recipient_name
                                                ?? 'Unavailable customer' }}

                                        </strong>

                                        <span class="vo-secondary-text">

                                            {{ $order->user?->email ?? '—' }}

                                        </span>

                                    </div>

                                </div>

                            </td>


                            <td>

                                <span class="vo-item-count">

                                    {{ number_format($order->item_count) }}

                                </span>

                            </td>


                            <td>

                                <strong class="vo-money">

                                    {{ $order->total_formatted }}

                                </strong>

                            </td>


                            <td>

                                <span class="vo-status vo-tone-{{ $statusTone($order->status->value) }}">

                                    <span class="vo-status-dot"></span>

                                    {{ $order->status->label() }}

                                </span>

                            </td>


                            <td>

                                <span class="vo-status vo-tone-{{ $statusTone($order->payment_status->value) }}">

                                    <span class="vo-status-dot"></span>

                                    {{ $order->payment_status->label() }}

                                </span>

                            </td>


                            <td>

                                <span class="vo-status vo-tone-{{ $statusTone($order->fulfillment_status->value) }}">

                                    <span class="vo-status-dot"></span>

                                    {{ $order->fulfillment_status->label() }}

                                </span>

                            </td>


                            <td>

                                <a href="{{ route('admin.orders.show', $order) }}"
                                   class="vo-view-button"
                                   aria-label="View order {{ $order->order_number }}"
                                   title="View order">

                                    <i data-lucide="arrow-up-right"></i>

                                </a>

                            </td>

                        </tr>

                    @empty

                        <tr>

                            <td colspan="8">

                                <div class="vo-empty-state">

                                    <div class="vo-empty-icon">

                                        <i data-lucide="shopping-bag"></i>

                                    </div>

                                    <h3>No orders found</h3>

                                    @if(collect($filters)->filter()->isNotEmpty())

                                        <p>
                                            No orders match your current
                                            search or filters.
                                        </p>

                                        <a href="{{ route('admin.orders.index') }}"
                                           class="vo-button vo-button-secondary">

                                            Clear filters

                                        </a>

                                    @else

                                        <p>
                                            Customer orders will appear here
                                            when they are placed through
                                            your storefront.
                                        </p>

                                    @endif

                                </div>

                            </td>

                        </tr>

                    @endforelse

                </tbody>

            </table>

        </div>


        {{-- PAGINATION --}}

        <div class="vo-pagination">

            <span class="vo-secondary-text">

                @if($orders->total() > 0)

                    Showing {{ $orders->firstItem() }}
                    to {{ $orders->lastItem() }}
                    of {{ number_format($orders->total()) }} orders

                @else

                    Showing 0 orders

                @endif

            </span>

            @if($orders->hasPages())

                <nav class="vo-pagination-links"
                     aria-label="Order pagination">

                    @if($orders->onFirstPage())

                        <span class="vo-page-link vo-disabled">
                            Previous
                        </span>

                    @else

                        <a href="{{ $orders->previousPageUrl() }}"
                           class="vo-page-link">

                            <i data-lucide="chevron-left"></i>

                            Previous

                        </a>

                    @endif

                    <span class="vo-page-indicator">

                        {{ $orders->currentPage() }}
                        /
                        {{ $orders->lastPage() }}

                    </span>

                    @if($orders->hasMorePages())

                        <a href="{{ $orders->nextPageUrl() }}"
                           class="vo-page-link">

                            Next

                            <i data-lucide="chevron-right"></i>

                        </a>

                    @else

                        <span class="vo-page-link vo-disabled">
                            Next
                        </span>

                    @endif

                </nav>

            @endif

        </div>

    </section>


    {{-- SECURITY INFORMATION --}}

    <div class="vo-security-note">

        <i data-lucide="shield-check"></i>

        <div>

            <strong>Protected order management</strong>

            <p>
                Payment confirmation is controlled by the
                payment verification system. Administrators
                cannot manually mark unverified orders as paid.
            </p>

        </div>

    </div>

</div>

@endsection

@push('scripts')

    <script src="{{ asset('js/admin-orders.js') }}"></script>

@endpush