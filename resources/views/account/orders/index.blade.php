@extends('account.layout')

@section('title', 'My Orders')

@section('content')

<link rel="stylesheet" href="{{ asset('css/customer-orders.css') }}">

<div class="vo-page">

    <header class="vo-heading">
        <span class="vo-eyebrow">YOUR PURCHASES</span>
        <h2>My orders.</h2>
        <p>View your purchases, manage payments and follow your deliveries.</p>
    </header>

    <nav class="vo-tabs" aria-label="Order filters">

        @foreach([
            'all' => 'All orders',
            'active' => 'In progress',
            'delivered' => 'Delivered',
            'pending' => 'Awaiting payment',
            'cancelled' => 'Cancelled / expired',
            'refunded' => 'Refunded'
        ] as $value => $label)

            <a href="{{ route('account.orders', [
                'filter' => $value,
                'search' => $search
            ]) }}"
               class="{{ $filter === $value ? 'is-active' : '' }}"
               @if($filter === $value) aria-current="page" @endif>

                {{ $label }}

            </a>

        @endforeach

    </nav>

    <form action="{{ route('account.orders') }}"
          method="GET"
          class="vo-search-form">

        <input type="hidden" name="filter" value="{{ $filter }}">

        <div class="vo-search">

            <svg width="19" height="19"
                 viewBox="0 0 24 24"
                 fill="none"
                 stroke="currentColor"
                 stroke-width="1.5"
                 aria-hidden="true">

                <circle cx="11" cy="11" r="7"/>
                <path d="m16 16 5 5"/>

            </svg>

            <input type="search"
                   name="search"
                   value="{{ $search }}"
                   maxlength="100"
                   aria-label="Search orders"
                   placeholder="Search by order number or product">

        </div>

        <button type="submit" class="vo-button">
            Search
        </button>

        @if($search !== '')

            <a href="{{ route('account.orders', ['filter' => $filter]) }}"
               class="vo-button vo-outline">
                Clear
            </a>

        @endif

    </form>

    <div class="vo-result-count">
        {{ $orders->total() }}
        {{ $orders->total() === 1 ? 'order' : 'orders' }}
    </div>

    <div class="vo-orders">

        @forelse($orders as $order)

            @php
                $review = !$order->confirmed_at
                    && $order->latestPayment
                    && (
                        $order->latestPayment->requires_review
                        || $order->latestPayment->provider_status === 'success'
                    );

                $displayStatus = match (true) {
                    $review => 'Payment under review',
                    $order->isCancelled() => 'Cancelled',
                    $order->isExpired() => 'Reservation expired',
                    $order->payment_status->value === 'refunded' => 'Refunded',
                    $order->payment_status->value === 'disputed' => 'Payment disputed',
                    $order->status->value === 'on_hold' => 'On hold',
                    !$order->confirmed_at => $order->payment_status->label(),
                    default => $order->fulfillment_status->label(),
                };
            @endphp

            <article class="vo-order">

                <header class="vo-order-header">

                    <div>

                        <span class="vo-label">ORDER REFERENCE</span>

                        <strong class="vo-reference">
                            {{ $order->order_number }}
                        </strong>

                        <p class="vo-order-date">
                            Placed {{ $order->created_at
                                ->timezone('Africa/Lagos')
                                ->format('d F Y') }}
                        </p>

                    </div>

                    <span class="vo-status">
                        <span></span>
                        {{ $displayStatus }}
                    </span>

                </header>

                <div class="vo-product-list">

                    @foreach($order->items->take(3) as $item)

                        <div class="vo-product">

                            <a href="{{ route('account.orders.show', ['order' => $order->public_id]) }}"
   class="vo-product-image">

                                @if($item->image_path)

                                    <img src="{{ asset($item->image_path) }}"
                                         alt="{{ $item->product_name }}"
                                         loading="lazy">

                                @else

                                    <span>VTB</span>

                                @endif

                            </a>

                            <div class="vo-product-info">
<h3>
    <a href="{{ route('account.orders.show', ['order' => $order->public_id]) }}">
        {{ $item->product_name }}
    </a>
</h3>

                                <p>
                                    Colour: {{ $item->color }}
                                </p>

                                <p>
                                    Size: {{ $item->size }}
                                </p>

                                <p>
                                    Quantity: {{ $item->quantity }}
                                </p>

                                <strong>
                                    {{ $order->formatMoney($item->total_minor) }}
                                </strong>

                            </div>

                        </div>

                    @endforeach

                    @if($order->items->count() > 3)

                        <a class="vo-text-link"
                           href="{{ route('account.orders.show', $order->public_id) }}">

                            View {{ $order->items->count() - 3 }} more items

                        </a>

                    @endif

                </div>

                <div class="vo-order-bottom">

                    <div class="vo-order-total">

                        <span>Order total</span>

                        <strong>{{ $order->total_formatted }}</strong>

                        <small>{{ $order->payment_status->label() }}</small>

                    </div>

                    <div class="vo-order-actions">

                        @if($order->canAttemptPayment() && !$order->latestPayment)

                            <a href="{{ route('checkout.payment', $order->public_id) }}"
                               class="vo-button">

                                Complete payment

                            </a>

                        @elseif($order->latestPayment && !$order->confirmed_at)

                            <a href="{{ route('checkout.processing', $order->public_id) }}"
                               class="vo-button">

                                Check payment

                            </a>

                        @endif

                        <a href="{{ route('account.orders.show', $order->public_id) }}"
                           class="vo-button vo-outline">

                            Order details <span>↗</span>

                        </a>

                        @if(
                            $order->confirmed_at
                            && !$order->isDelivered()
                            && !$order->isCancelled()
                            && !$order->isExpired()
                        )

                            <a href="{{ route('account.orders.show', $order->public_id) }}#delivery-tracker"
                               class="vo-button">

                                Track order <span>→</span>

                            </a>

                        @endif

                    </div>

                </div>

            </article>

        @empty

            <div class="vo-empty">

                <svg width="48" height="48"
                     viewBox="0 0 24 24"
                     fill="none"
                     stroke="currentColor"
                     stroke-width="1"
                     aria-hidden="true">

                    <path d="m12 3 9 5v8l-9 5-9-5V8z"/>
                    <path d="m3 8 9 5 9-5M12 13v8"/>

                </svg>

                <h2>
                    {{ $search || $filter !== 'all'
                        ? 'No matching orders.'
                        : 'Your order history is empty.' }}
                </h2>

                <p>
                    {{ $search || $filter !== 'all'
                        ? 'Try another search or select a different filter.'
                        : 'Your purchases will appear here once you place an order.' }}
                </p>

                <a href="{{ $search || $filter !== 'all'
                    ? route('account.orders')
                    : route('shop.index') }}"
                   class="vo-button">

                    {{ $search || $filter !== 'all'
                        ? 'View all orders'
                        : 'Explore the collection' }}

                    ↗

                </a>

            </div>

        @endforelse

    </div>

    @if($orders->hasPages())

        <div class="vo-pagination">
            {{ $orders->links() }}
        </div>

    @endif

</div>

@endsection