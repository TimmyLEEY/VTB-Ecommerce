<!DOCTYPE html>
<html lang="en">
<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <meta name="robots" content="noindex, nofollow">

    <title>Receipt {{ $order->order_number }} | VTB</title>

    <style>

        * { box-sizing: border-box; }

        body {
            margin: 0;
            padding: 30px 15px;
            background: #f4f3ef;
            color: #171717;
            font-family: Arial, sans-serif;
            font-size: 13px;
        }

        .receipt {
            max-width: 800px;
            margin: auto;
            padding: 45px;
            background: #fff;
            border: 1px solid #e4e1da;
        }

        header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 20px;
            padding-bottom: 25px;
            border-bottom: 2px solid #171717;
        }

        .brand {
            font-size: 35px;
            font-weight: 800;
            letter-spacing: 7px;
        }

        .eyebrow {
            font-size: 9px;
            letter-spacing: 2px;
            color: #777;
        }

        h1 {
            font-size: 30px;
            margin: 10px 0;
        }

        p {
            line-height: 1.7;
            margin: 5px 0;
        }

        .information {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 25px;
            margin: 30px 0;
            overflow-wrap: anywhere;
        }

        .table-wrapper {
            overflow-x: auto;
        }

        table {
            width: 100%;
            border-collapse: collapse;
            text-align: left;
        }

        th {
            background: #f5f4f0;
            padding: 12px;
            font-size: 10px;
            text-transform: uppercase;
        }

        td {
            padding: 16px 12px;
            border-bottom: 1px solid #eee;
        }

        .summary {
            max-width: 350px;
            margin: 25px 0 25px auto;
        }

        .summary div {
            display: flex;
            justify-content: space-between;
            gap: 20px;
            padding: 10px 0;
        }

        .total {
            border-top: 2px solid #171717;
            font-size: 18px;
            font-weight: bold;
        }

        .notice {
            padding: 15px;
            background: #f5f4f0;
            line-height: 1.7;
        }

        .actions {
            max-width: 800px;
            margin: 0 auto 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
        }

        .actions button {
            border: 0;
            background: #171717;
            color: #fff;
            padding: 14px 20px;
            cursor: pointer;
        }

        .actions a {
            color: #171717;
            text-decoration: none;
        }

        footer {
            text-align: center;
            margin-top: 35px;
            padding-top: 25px;
            border-top: 1px solid #ddd;
        }

        @media(max-width: 600px) {

            .receipt {
                padding: 22px;
            }

            .information {
                grid-template-columns: 1fr;
            }

            h1 {
                font-size: 24px;
            }

            td, th {
                padding: 10px 6px;
                font-size: 11px;
            }
        }

        @media print {

            body {
                padding: 0;
                background: white;
            }

            .actions {
                display: none;
            }

            .receipt {
                border: 0;
                padding: 15px;
                max-width: none;
            }

            tr {
                break-inside: avoid;
            }
        }

    </style>

</head>

<body>

    <div class="actions">

        <a href="{{ route('account.orders.show', $order->public_id) }}">

            ← Back to order

        </a>

        <button type="button" onclick="window.print()">

            Print / Save PDF

        </button>

    </div>

    <main class="receipt">

        <header>

            <div>

                <div class="brand">VTB</div>

                <p class="eyebrow">VICTORY THROUGH BELIEF</p>

            </div>

            <div>

                <span class="eyebrow">PAYMENT RECORD</span>

                <h1>Receipt.</h1>

            </div>

        </header>

        <section class="information">

            <div>

                <span class="eyebrow">CUSTOMER</span>

                <p><strong>{{ $order->customer_name }}</strong></p>

                <p>{{ $order->customer_email }}</p>

                @if($order->shippingAddress)

                    <p>{{ $order->shippingAddress->address_line_1 }}</p>

                    <p>
                        {{ $order->shippingAddress->city }},
                        {{ $order->shippingAddress->state }}
                    </p>

                @endif

            </div>

            <div>

                <span class="eyebrow">ORDER INFORMATION</span>

                <p><strong>{{ $order->order_number }}</strong></p>

                <p>
                    Order date:
                    {{ $order->created_at->timezone('Africa/Lagos')->format('d M Y') }}
                </p>

                <p>
                    Payment date:
                    {{ $order->paid_at?->timezone('Africa/Lagos')->format('d M Y, h:i A') }}
                </p>

                <p>
                    Status: {{ $order->payment_status->label() }}
                </p>

                <p>Payment provider: Paystack</p>

            </div>

        </section>

        <div class="table-wrapper">

            <table>

                <thead>

                    <tr>
                        <th>Product</th>
                        <th>Qty</th>
                        <th>Unit price</th>
                        <th>Total</th>
                    </tr>

                </thead>

                <tbody>

                    @foreach($order->items as $item)

                        <tr>

                            <td>

                                <strong>{{ $item->product_name }}</strong>

                                <p>{{ $item->color }} / {{ $item->size }}</p>

                            </td>

                            <td>{{ $item->quantity }}</td>

                            <td>
                                {{ $order->formatMoney($item->unit_price_minor) }}
                            </td>

                            <td>
                                {{ $order->formatMoney($item->total_minor) }}
                            </td>

                        </tr>

                    @endforeach

                </tbody>

            </table>

        </div>

        <section class="summary">

            <div>
                <span>Subtotal</span>
                <strong>{{ $order->subtotal_formatted }}</strong>
            </div>

            <div>
                <span>Discount</span>
                <strong>{{ $order->discount_formatted }}</strong>
            </div>

            <div>
                <span>Delivery</span>
                <strong>{{ $order->shipping_fee_formatted }}</strong>
            </div>

            <div>
                <span>Tax</span>
                <strong>{{ $order->formatMoney($order->tax_minor) }}</strong>
            </div>

            <div class="total">
                <span>Amount paid</span>
                <strong>{{ $order->paid_formatted }}</strong>
            </div>

            @if($order->refunded_minor > 0)

                <div>
                    <span>Refunded</span>
                    <strong>{{ $order->refunded_formatted }}</strong>
                </div>

                <div class="total">
                    <span>Net payment</span>
                    <strong>
                        {{ $order->formatMoney($order->net_paid_minor) }}
                    </strong>
                </div>

            @endif

        </section>

        <div class="notice">

            This receipt records your verified order payment
            and its current payment status.

            @if($order->usesManualDelivery())

                Delivery charges arranged separately are not
                included in this payment receipt.

            @endif

        </div>

        <footer>

            <strong>Thank you for believing in VTB.</strong>

            <p class="eyebrow">DESIGNED FOR INDIVIDUALITY</p>

        </footer>

    </main>

</body>
</html>