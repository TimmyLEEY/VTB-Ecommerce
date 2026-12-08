
@extends('admin.layout')

@section('title', 'Dashboard')

@section('breadcrumb', 'Overview')

@section('content')

@php
    $money = fn ($amount) =>
        '₦' . number_format($amount / 100, 2);

    $hour = (int) now()->format('H');

    $greeting = $hour < 12
        ? 'Good morning'
        : ($hour < 17 ? 'Good afternoon' : 'Good evening');

    $cards = [
        [
            'label' => 'Gross revenue',
            'value' => $money($statistics['total_revenue']),
            'icon' => 'wallet',
            'description' => $money($statistics['today_revenue']) . ' today',
        ],
        [
            'label' => 'Total orders',
            'value' => number_format($statistics['total_orders']),
            'icon' => 'shopping-bag',
            'description' => $statistics['confirmed_orders'] . ' confirmed orders',
        ],
        [
            'label' => 'Customers',
            'value' => number_format($statistics['total_customers']),
            'icon' => 'users',
            'description' => 'Registered customer accounts',
        ],
        [
            'label' => 'Products',
            'value' => number_format($statistics['total_products']),
            'icon' => 'shirt',
            'description' => 'Total catalogue products',
        ],
    ];

    $maximumSale = max(
        1,
        ...array_column($sales, 'amount')
    );

    $weeklyRevenue = array_sum(
        array_column($sales, 'amount')
    );
@endphp

<section class="va-page-heading">

    <div>

        <span class="va-eyebrow">
            VTB BUSINESS INTELLIGENCE
        </span>

        <h1>
            {{ $greeting }}, {{ explode(' ', $admin->name)[0] }}.
        </h1>

        <p>
            Here's what's happening with your business.
        </p>

    </div>

    <a href="{{ route('home') }}"
       target="_blank"
       rel="noopener noreferrer"
       class="va-button va-button-outline">

        View storefront

        <i data-lucide="arrow-up-right"></i>

    </a>

</section>

<section class="va-stat-grid">

    @foreach($cards as $card)

        <article class="va-stat-card">

            <div class="va-stat-top">

                <span>{{ $card['label'] }}</span>

                <div class="va-stat-icon">

                    <i data-lucide="{{ $card['icon'] }}"></i>

                </div>

            </div>

            <h2>{{ $card['value'] }}</h2>

            <p>{{ $card['description'] }}</p>

        </article>

    @endforeach

</section>

<section class="va-dashboard-grid">

    <article class="va-panel">

        <div class="va-panel-heading">

            <div>

                <h2>Sales performance</h2>

                <p>Gross payments applied over the last seven days.</p>

            </div>

            <span class="va-period">
                Last 7 days
            </span>

        </div>

        <div class="va-chart-total">

            {{ $money($weeklyRevenue) }}

            <small>Seven-day gross revenue</small>

        </div>

        <div class="va-chart">

            @foreach($sales as $sale)

                <div class="va-chart-column">

                    <span class="va-chart-value">

                        {{ $money($sale['amount']) }}

                    </span>

                    <div class="va-chart-track">

                        <div
                            class="va-chart-bar"
                            style="height: {{ ($sale['amount'] / $maximumSale) * 100 }}%"
                            title="{{ $sale['date'] }}: {{ $money($sale['amount']) }}"
                        ></div>

                    </div>

                    <strong>{{ $sale['label'] }}</strong>

                    <small>{{ $sale['date'] }}</small>

                </div>

            @endforeach

        </div>

    </article>

    <article class="va-panel">

        <div class="va-panel-heading">

            <div>

                <h2>Order overview</h2>

                <p>Current order activity.</p>

            </div>

            <i data-lucide="package-check"></i>

        </div>

        @foreach([
            ['All orders', 'shopping-bag', 'total_orders'],
            ['Confirmed', 'check-circle', 'confirmed_orders'],
            ['Awaiting payment', 'clock', 'pending_orders'],
            ['Delivered', 'truck', 'delivered_orders'],
        ] as [$label, $icon, $key])

            <div class="va-overview-row">

                <div class="va-overview-icon">

                    <i data-lucide="{{ $icon }}"></i>

                </div>

                <span>{{ $label }}</span>

                <strong>
                    {{ number_format($statistics[$key]) }}
                </strong>

            </div>

        @endforeach

        <div class="va-overview-note">

            <i data-lucide="info"></i>

            <p>
                Confirmed orders include orders that have
                already been delivered.
            </p>

        </div>

    </article>

</section>

<section class="va-panel va-orders-panel">

    <div class="va-panel-heading">

        <div>

            <h2>Recent orders</h2>

            <p>The latest orders placed through your storefront.</p>

        </div>

        @if(Route::has('admin.orders.index'))

            <a href="{{ route('admin.orders.index') }}"
               class="va-button va-button-outline">

                All orders

                <i data-lucide="arrow-right"></i>

            </a>

        @endif

    </div>

    <div class="va-table-wrapper">

        <table class="va-table">

            <thead>

                <tr>
                    <th>Order reference</th>
                    <th>Date</th>
                    <th>Total</th>
                    <th>Payment</th>
                    <th>Fulfillment</th>
                </tr>

            </thead>

            <tbody>

                @forelse($recentOrders as $order)

                    @php
                        $paymentStatus = $order->payment_status->value;

                        $fulfillmentStatus = $order->fulfillment_status->value;

                        $paymentClass = match($paymentStatus) {
                            'paid' => 'green',
                            'pending', 'unpaid' => 'amber',
                            'failed', 'disputed', 'review_required' => 'red',
                            default => 'neutral',
                        };
                    @endphp

                    <tr>

                        <td>
                            <strong>{{ $order->order_number }}</strong>
                        </td>

                        <td>
                            {{ $order->created_at->format('d M Y') }}
                        </td>

                        <td>
                            {{ $order->formatted_total }}
                        </td>

                        <td>

                            <span class="va-status {{ $paymentClass }}">

                                {{ \Illuminate\Support\Str::headline($paymentStatus) }}

                            </span>

                        </td>

                        <td>

                            <span class="va-status neutral">

                                {{ \Illuminate\Support\Str::headline($fulfillmentStatus) }}

                            </span>

                        </td>

                    </tr>

                @empty

                    <tr>

                        <td colspan="5" class="va-empty">

                            <i data-lucide="shopping-bag"></i>

                            <h3>No orders yet</h3>

                            <p>New customer orders will appear here.</p>

                        </td>

                    </tr>

                @endforelse

            </tbody>

        </table>

    </div>

</section>

@endsection
