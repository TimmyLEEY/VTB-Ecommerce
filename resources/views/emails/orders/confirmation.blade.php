<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Your VTB Order Is Confirmed</title>

</head>

<body style="
    margin:0;
    padding:0;
    background-color:#f0eee9;
    font-family:Arial,Helvetica,sans-serif;
    color:#171717;
">

<table role="presentation"
       width="100%"
       cellspacing="0"
       cellpadding="0"
       border="0">

    <tr>

        <td align="center"
            style="padding:30px 12px;">

            <table role="presentation"
                   width="100%"
                   cellspacing="0"
                   cellpadding="0"
                   border="0"
                   style="
                       max-width:620px;
                       background-color:#faf9f6;
                   ">

                <!-- Brand Header -->

                <tr>

                    <td align="center"
                        style="
                            background-color:#171717;
                            padding:38px 20px;
                        ">

                        <div style="
                            font-size:32px;
                            font-weight:bold;
                            letter-spacing:12px;
                            color:#ffffff;
                        ">
                            VTB
                        </div>

                        <div style="
                            color:#bcbcbc;
                            font-size:10px;
                            letter-spacing:3px;
                            margin-top:12px;
                        ">
                            THE SIGNATURE EXPERIENCE
                        </div>

                    </td>

                </tr>

                <!-- Confirmation Hero -->

                <tr>

                    <td align="center"
                        style="padding:45px 25px 30px;">

                        <div style="
                            width:65px;
                            height:65px;
                            line-height:65px;
                            border:1px solid #42805a;
                            border-radius:50%;
                            color:#42805a;
                            font-size:32px;
                            margin:0 auto 25px;
                        ">
                            &#10003;
                        </div>

                        <div style="
                            font-size:10px;
                            font-weight:bold;
                            letter-spacing:3px;
                            color:#777777;
                        ">
                            ORDER CONFIRMED
                        </div>

                        <h1 style="
                            font-size:32px;
                            font-weight:normal;
                            line-height:1.25;
                            letter-spacing:-1px;
                            margin:18px 0;
                        ">
                            Good taste.<br>
                            Great choice.
                        </h1>

                        <p style="
                            font-size:14px;
                            line-height:1.9;
                            color:#666666;
                            margin:0;
                        ">

                            Hello {{ $order->customer_name }},

                            <br><br>

                            Your payment has been successfully
                            confirmed. Thank you for choosing VTB.

                            We're getting your order ready
                            for its next journey.

                        </p>

                    </td>

                </tr>

                <!-- Order Information -->

                <tr>

                    <td style="padding:0 25px 25px;">

                        <table role="presentation"
                               width="100%"
                               cellspacing="0"
                               cellpadding="0"
                               style="
                                   background-color:#ffffff;
                                   border:1px solid #e4e1dc;
                               ">

                            <tr>

                                <td style="padding:22px;">

                                    <div style="
                                        font-size:10px;
                                        letter-spacing:2px;
                                        color:#777777;
                                    ">
                                        YOUR ORDER
                                    </div>

                                    <p style="
                                        font-size:15px;
                                        font-weight:bold;
                                        overflow-wrap:anywhere;
                                    ">
                                        {{ $order->order_number }}
                                    </p>

                                    <p style="
                                        font-size:12px;
                                        color:#777777;
                                    ">

                                        Confirmed:

                                        {{ \Illuminate\Support\Carbon::parse($order->confirmed_at)->format('d F Y') }}

                                    </p>

                                </td>

                            </tr>

                        </table>

                    </td>

                </tr>

                <!-- Purchased Products -->

                <tr>

                    <td style="padding:0 25px 25px;">

                        <table role="presentation"
                               width="100%"
                               cellspacing="0"
                               cellpadding="0"
                               style="
                                   background-color:#ffffff;
                                   border:1px solid #e4e1dc;
                               ">

                            <tr>

                                <td colspan="2"
                                    style="
                                        padding:22px;
                                        font-size:10px;
                                        letter-spacing:2px;
                                        color:#777777;
                                    ">
                                    ORDER SUMMARY
                                </td>

                            </tr>

                            @foreach($order->items as $item)

                                <tr>

                                    <td style="
                                        padding:18px 22px;
                                        border-top:1px solid #eeeeee;
                                    ">

                                        <strong style="
                                            font-size:14px;
                                        ">
                                            {{ $item->product_name }}
                                        </strong>

                                        <p style="
                                            font-size:12px;
                                            line-height:1.7;
                                            color:#777777;
                                            margin:7px 0 0;
                                        ">

                                            {{ $item->color }}

                                            /

                                            {{ $item->size }}

                                            <br>

                                            Quantity:
                                            {{ $item->quantity }}

                                        </p>

                                    </td>

                                    <td align="right"
                                        style="
                                            padding:18px 22px 18px 0;
                                            font-size:13px;
                                            font-weight:bold;
                                            border-top:1px solid #eeeeee;
                                        ">

                                        ₦{{ number_format($item->total_minor / 100, 2) }}

                                    </td>

                                </tr>

                            @endforeach

                            <!-- Subtotal -->

                            <tr>

                                <td style="
                                    padding:20px 22px 8px;
                                    border-top:1px solid #eeeeee;
                                    font-size:13px;
                                    color:#777777;
                                ">
                                    Subtotal
                                </td>

                                <td align="right"
                                    style="
                                        padding:20px 22px 8px 0;
                                        border-top:1px solid #eeeeee;
                                        font-size:13px;
                                    ">

                                    ₦{{ number_format($order->subtotal_minor / 100, 2) }}

                                </td>

                            </tr>

                            <!-- Discount -->

                            @if($order->discount_minor > 0)

                                <tr>

                                    <td style="
                                        padding:8px 22px;
                                        font-size:13px;
                                        color:#777777;
                                    ">
                                        Discount
                                    </td>

                                    <td align="right"
                                        style="
                                            padding:8px 22px 8px 0;
                                            font-size:13px;
                                        ">

                                        -₦{{ number_format($order->discount_minor / 100, 2) }}

                                    </td>

                                </tr>

                            @endif

                            <!-- Delivery -->

                            <tr>

                                <td style="
                                    padding:8px 22px;
                                    font-size:13px;
                                    color:#777777;
                                ">
                                    Delivery
                                </td>

                                <td align="right"
                                    style="
                                        padding:8px 22px 8px 0;
                                        font-size:13px;
                                    ">

                                    @if($order->shipping_mode->value === 'manual')

                                        Arranged separately

                                    @else

                                        ₦{{ number_format($order->shipping_fee_minor / 100, 2) }}

                                    @endif

                                </td>

                            </tr>

                            <!-- Tax -->

                            @if($order->tax_minor > 0)

                                <tr>

                                    <td style="
                                        padding:8px 22px;
                                        font-size:13px;
                                        color:#777777;
                                    ">
                                        Tax
                                    </td>

                                    <td align="right"
                                        style="
                                            padding:8px 22px 8px 0;
                                            font-size:13px;
                                        ">

                                        ₦{{ number_format($order->tax_minor / 100, 2) }}

                                    </td>

                                </tr>

                            @endif

                            <!-- Total Paid -->

                            <tr>

                                <td style="
                                    padding:22px;
                                    font-size:15px;
                                    font-weight:bold;
                                ">
                                    Total paid
                                </td>

                                <td align="right"
                                    style="
                                        padding:22px;
                                        font-size:18px;
                                        font-weight:bold;
                                    ">

                                    ₦{{ number_format($order->paid_minor / 100, 2) }}

                                </td>

                            </tr>

                        </table>

                    </td>

                </tr>

                <!-- Delivery Information -->

                <tr>

                    <td style="padding:0 25px 25px;">

                        <table role="presentation"
                               width="100%"
                               cellspacing="0"
                               cellpadding="0"
                               style="background-color:#f0eee9;">

                            <tr>

                                <td style="padding:22px;">

                                    <strong style="
                                        font-size:14px;
                                    ">
                                        What happens next?
                                    </strong>

                                    <p style="
                                        font-size:13px;
                                        line-height:1.8;
                                        color:#666666;
                                        margin-bottom:0;
                                    ">

                                        {{ $order->shipping_message ?: 'We will notify you as your order progresses through preparation and delivery.' }}

                                    </p>

                                </td>

                            </tr>

                        </table>

                    </td>

                </tr>

                <!-- View Order Button -->

                <tr>

                    <td align="center"
                        style="padding:5px 25px 35px;">

                        <a href="{{ $confirmationUrl }}"
                           style="
                               display:inline-block;
                               padding:18px 40px;
                               background-color:#171717;
                               color:#ffffff;
                               text-decoration:none;
                               font-size:12px;
                               font-weight:bold;
                               letter-spacing:1.5px;
                           ">

                            VIEW YOUR ORDER

                        </a>

                        <p style="
                            font-size:12px;
                            line-height:1.8;
                            color:#777777;
                            margin-top:25px;
                        ">

                            Thank you for choosing VTB.

                            <br>

                            We look forward to serving you again.

                        </p>

                    </td>

                </tr>

                <!-- Footer -->

                <tr>

                    <td align="center"
                        style="
                            background-color:#171717;
                            padding:30px 20px;
                        ">

                        <div style="
                            color:#ffffff;
                            font-size:20px;
                            font-weight:bold;
                            letter-spacing:7px;
                        ">
                            VTB
                        </div>

                        <p style="
                            color:#aaaaaa;
                            font-size:11px;
                            line-height:1.8;
                        ">

                            This is an automated
                            order confirmation email.

                            <br>

                            &copy; {{ date('Y') }} VTB.
                            All rights reserved.

                        </p>

                    </td>

                </tr>

            </table>

        </td>

    </tr>

</table>

</body>

</html>