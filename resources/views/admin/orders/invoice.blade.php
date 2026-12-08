<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <meta name="robots" content="noindex, nofollow">

    <title>Invoice - {{ $order->order_number }} | VTB</title>

    <link rel="stylesheet"
          href="{{ asset('css/admin-invoice.css') }}">

</head>

<body>

    {{-- INVOICE ACTIONS --}}

    <div class="invoice-toolbar">

        <a href="{{ route('admin.orders.show', $order) }}"
           class="invoice-button invoice-button-secondary">

            ← Back to order

        </a>

        <button type="button"
                id="print-invoice"
                class="invoice-button invoice-button-primary">

            Print / Save as PDF

        </button>

    </div>

    {{-- INVOICE DOCUMENT --}}

    <main class="invoice-document">

        {{-- HEADER --}}

        <header class="invoice-header">

            <div class="invoice-brand">

                <h1>VTB.</h1>

                <p>FASHION & LIFESTYLE</p>

            </div>

            <div class="invoice-heading">

                <h2>INVOICE</h2>

                <p>{{ $order->order_number }}</p>

                <span class="invoice-paid">

                    PAID

                </span>

            </div>

        </header>


        {{-- INVOICE INFORMATION --}}

        <section class="invoice-information">

            <div>

                <span class="invoice-label">

                    ORDER NUMBER

                </span>

                <strong>

                    {{ $order->order_number }}

                </strong>

            </div>

            <div>

                <span class="invoice-label">

                    PAYMENT DATE

                </span>

                <strong>

                    {{ $order->paid_at?->format('d F Y') ?? '—' }}

                </strong>

            </div>

            <div>

                <span class="invoice-label">

                    CURRENCY

                </span>

                <strong>

                    {{ $order->currency }}

                </strong>

            </div>

        </section>


        {{-- CUSTOMER ADDRESSES --}}

        <section class="invoice-addresses">

            <div class="invoice-address">

                <h3>BILLED TO</h3>

                @php

                    $billingAddress =
                        $order->billingAddress
                        ?? $order->shippingAddress;

                @endphp

                @if($billingAddress)

                    @foreach($billingAddress->address_lines as $line)

                        <p>{{ $line }}</p>

                    @endforeach

                @else

                    <p>{{ $order->user?->name ?? 'Customer' }}</p>

                @endif

                @if($order->user?->email)

                    <p>{{ $order->user->email }}</p>

                @endif

            </div>

            <div class="invoice-address">

                <h3>SHIPPING ADDRESS</h3>

                @if($order->shippingAddress)

                    @foreach($order->shippingAddress->address_lines as $line)

                        <p>{{ $line }}</p>

                    @endforeach

                @else

                    <p>No shipping address recorded.</p>

                @endif

            </div>

        </section>


        {{-- PURCHASED PRODUCTS --}}

        <section class="invoice-items">

            <table class="invoice-table">

                <thead>

                    <tr>

                        <th>DESCRIPTION</th>

                        <th class="text-center">QTY</th>

                        <th class="text-right">UNIT PRICE</th>

                        <th class="text-right">TOTAL</th>

                    </tr>

                </thead>

                <tbody>

                    @foreach($order->items as $item)

                        <tr>

                            <td>

                                <strong>

                                    {{ $item->product_name ?? 'Product' }}

                                </strong>

                                @if($item->variant_description)

                                    <span class="invoice-item-meta">

                                        {{ $item->variant_description }}

                                    </span>

                                @endif

                                @if($item->sku ?? null)

                                    <span class="invoice-item-meta">

                                        SKU: {{ $item->sku }}

                                    </span>

                                @endif

                                @if($item->discount_minor > 0)

                                    <span class="invoice-item-meta">

                                        Discount:
                                        {{ $order->formatMoney(
                                            $item->discount_minor
                                        ) }}

                                    </span>

                                @endif

                            </td>

                            <td class="text-center">

                                {{ $item->quantity }}

                            </td>

                            <td class="text-right">

                                {{ $order->formatMoney(
                                    $item->unit_price_minor
                                ) }}

                            </td>

                            <td class="text-right">

                                {{ $order->formatMoney(
                                    $item->total_minor
                                ) }}

                            </td>

                        </tr>

                    @endforeach

                </tbody>

            </table>

        </section>


        {{-- FINANCIAL SUMMARY --}}

        <section class="invoice-summary">

            <div class="invoice-payment-information">

                <h3>PAYMENT INFORMATION</h3>

                <p>

                    Payment status:

                    <strong>Paid</strong>

                </p>

                <p>

                    Payment received:

                    {{ $order->paid_at?->format('d M Y') ?? '—' }}

                </p>

                <p>

                    Items purchased: {{ $order->item_count }}

                </p>

                @if($order->usesManualDelivery())

                    <p>

                        Delivery charges are arranged separately.

                    </p>

                @endif

            </div>

            <div class="invoice-totals">

                <div class="invoice-total-row">

                    <span>Subtotal</span>

                    <strong>

                        {{ $order->subtotal_formatted }}

                    </strong>

                </div>

                <div class="invoice-total-row">

                    <span>Discount</span>

                    <strong>

                        {{ $order->discount_formatted }}

                    </strong>

                </div>

                <div class="invoice-total-row">

                    <span>Shipping</span>

                    <strong>

                        {{ $order->shipping_fee_formatted }}

                    </strong>

                </div>

                <div class="invoice-total-row">

                    <span>Tax</span>

                    <strong>

                        {{ $order->formatMoney(
                            $order->tax_minor
                        ) }}

                    </strong>

                </div>

                <div class="invoice-total-row invoice-grand-total">

                    <span>Order total</span>

                    <strong>

                        {{ $order->total_formatted }}

                    </strong>

                </div>

                <div class="invoice-amount-paid">

                    <span>TOTAL PAID</span>

                    <strong>

                        {{ $order->paid_formatted }}

                    </strong>

                </div>

                <div class="invoice-total-row">

                    <span>Outstanding balance</span>

                    <strong>

                        {{ $order->formatMoney(
                            $order->outstanding_minor
                        ) }}

                    </strong>

                </div>

            </div>

        </section>


        {{-- FOOTER --}}

        <footer class="invoice-footer">

            <div class="invoice-footer-brand">

                VTB.

            </div>

            <h3>

                Thank you for shopping with VTB.

            </h3>

            <p>

                This document was generated electronically
                from your verified order information.

            </p>

            <span>

                Please retain this invoice for your records.

            </span>

        </footer>

    </main>

    <script src="{{ asset('js/admin-invoice.js') }}"></script>

</body>

</html>