<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <meta name="csrf-token"
          content="{{ csrf_token() }}">

    <meta name="robots"
          content="noindex, nofollow">

    <title>Confirming Payment | VTB</title>

    @vite([
        'resources/css/app.css',
        'resources/js/app.js'
    ])

    <style>
        .vp-page {
            margin: 0;
            min-height: 100dvh;
            background: #faf9f6;
            color: #171717;
            font-family: 'Manrope', Arial, sans-serif;
        }

        .vp-header {
            height: 85px;
            padding: 0 6%;
            display: flex;
            align-items: center;
            justify-content: space-between;
            border-bottom: 1px solid #e8e5df;
        }

        .vp-brand {
            font-size: 26px;
            font-weight: 800;
            letter-spacing: 7px;
            text-decoration: none;
            color: #171717;
        }

        .vp-security {
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: 12px;
            color: #777;
        }

        .vp-main {
            min-height: calc(100dvh - 165px);
            display: grid;
            place-items: center;
            padding: 45px 20px;
        }

        .vp-card {
            width: 100%;
            max-width: 570px;
            text-align: center;
            box-sizing: border-box;
        }

        .vp-indicator {
            width: 106px;
            height: 106px;
            position: relative;
            display: grid;
            place-items: center;
            margin: 0 auto 36px;
        }

        .vp-ring {
            position: absolute;
            inset: 0;
            border: 2px solid #e4e1db;
            border-top-color: #171717;
            border-radius: 50%;
            animation: vp-spin 1.2s linear infinite;
        }

        .vp-indicator svg {
            width: 35px;
            height: 35px;
            stroke-width: 1.4;
        }

        .vp-eyebrow {
            font-size: 10px;
            font-weight: 700;
            letter-spacing: 3px;
            color: #777;
            margin-bottom: 16px;
        }

        .vp-title {
            font-size: clamp(30px, 5vw, 43px);
            line-height: 1.2;
            letter-spacing: -1.8px;
            font-weight: 600;
            margin: 0 0 18px;
        }

        .vp-description {
            font-size: 14px;
            line-height: 1.9;
            color: #737373;
            max-width: 430px;
            margin: 0 auto 30px;
        }

        .vp-order {
            border: 1px solid #e5e2dc;
            background: #fff;
            padding: 22px;
            text-align: left;
            margin-bottom: 18px;
        }

        .vp-order-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
            font-size: 13px;
        }

        .vp-order-row + .vp-order-row {
            border-top: 1px solid #eee;
            padding-top: 16px;
            margin-top: 16px;
        }

        .vp-order-label {
            color: #777;
        }

        .vp-order-value {
            font-weight: 700;
            overflow-wrap: anywhere;
            text-align: right;
        }

        .vp-notice {
            background: #f0eee9;
            padding: 18px;
            font-size: 12px;
            line-height: 1.8;
            color: #666;
        }

        .vp-status {
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 9px;
            margin: 26px 0;
            font-size: 12px;
            color: #777;
        }

        .vp-dot {
            width: 7px;
            height: 7px;
            background: #b88a49;
            border-radius: 50%;
            animation: vp-pulse 1.6s infinite;
        }

        .vp-actions {
            display: grid;
            gap: 12px;
        }

        .vp-button {
            min-height: 52px;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 14px 20px;
            background: #171717;
            color: #fff;
            font: inherit;
            font-size: 13px;
            font-weight: 600;
            text-decoration: none;
            border: 1px solid #171717;
            cursor: pointer;
            transition: opacity .2s;
        }

        .vp-button:hover {
            opacity: .85;
        }

        .vp-button:disabled {
            opacity: .45;
            cursor: not-allowed;
        }

        .vp-button-outline {
            background: transparent;
            color: #171717;
            border-color: #d9d6d0;
        }

        .vp-footer {
            text-align: center;
            padding: 25px 20px;
            border-top: 1px solid #e8e5df;
            color: #888;
            font-size: 11px;
            letter-spacing: .5px;
        }

        .vp-page [hidden] {
            display: none !important;
        }

        .vp-card[data-state="review"] .vp-ring,
        .vp-card[data-state="waiting"] .vp-ring,
        .vp-card[data-state="expired"] .vp-ring,
        .vp-card[data-state="confirmed"] .vp-ring {
            animation: none;
        }

        .vp-card[data-state="confirmed"] .vp-ring {
            border-color: #42805a;
        }

        .vp-card[data-state="confirmed"] .vp-dot {
            background: #42805a;
            animation: none;
        }

        .vp-card[data-state="review"] .vp-dot,
        .vp-card[data-state="waiting"] .vp-dot,
        .vp-card[data-state="expired"] .vp-dot {
            animation: none;
        }

        @keyframes vp-spin {
            to {
                transform: rotate(360deg);
            }
        }

        @keyframes vp-pulse {
            50% {
                opacity: .3;
            }
        }

        @media (max-width: 600px) {
            .vp-header {
                height: 70px;
                padding: 0 20px;
            }

            .vp-brand {
                font-size: 21px;
            }

            .vp-main {
                min-height: calc(100dvh - 145px);
            }

            .vp-indicator {
                width: 85px;
                height: 85px;
                margin-bottom: 28px;
            }

            .vp-order {
                padding: 18px;
            }

            .vp-order-row {
                font-size: 11px;
            }
        }

        @media (prefers-reduced-motion: reduce) {
            .vp-ring,
            .vp-dot {
                animation: none;
            }
        }
    </style>
</head>

<body class="vp-page">

    <header class="vp-header">

        <a href="{{ url('/') }}"
           class="vp-brand">
            VTB
        </a>

        <div class="vp-security">

            <svg width="15"
                 height="15"
                 viewBox="0 0 24 24"
                 fill="none"
                 stroke="currentColor"
                 stroke-width="1.5">

                <rect x="5"
                      y="10"
                      width="14"
                      height="11"
                      rx="2"/>

                <path d="M8 10V7a4 4 0 0 1 8 0v3"/>

            </svg>

            Secure checkout

        </div>

    </header>

    <main class="vp-main">

        <section
            id="payment-processing"
            class="vp-card"
            data-state="processing"
            data-status-url="{{ route('checkout.payment.status', $order->public_id) }}"
            data-verify-url="{{ route('checkout.payment.verify', $order->public_id) }}"
            data-confirmation-url="{{ route('checkout.confirmation', $order->public_id) }}"
            data-checkout-url="{{ route('checkout.index') }}"
            data-has-payment="{{ $payment ? '1' : '0' }}"
        >

            <div class="vp-indicator">

                <div class="vp-ring"></div>

                <svg id="vp-lock-icon"
                     viewBox="0 0 24 24"
                     fill="none"
                     stroke="currentColor"
                     stroke-linecap="round"
                     stroke-linejoin="round">

                    <rect x="5"
                          y="10"
                          width="14"
                          height="11"
                          rx="2"/>

                    <path d="M8 10V7a4 4 0 0 1 8 0v3"/>

                </svg>

                <svg id="vp-success-icon"
                     viewBox="0 0 24 24"
                     fill="none"
                     stroke="#42805a"
                     stroke-linecap="round"
                     stroke-linejoin="round"
                     hidden>

                    <path d="M5 12l4 4L19 6"/>

                </svg>

            </div>

            <div class="vp-eyebrow">
                SECURE PAYMENT VERIFICATION
            </div>

            <h1 id="vp-title"
                class="vp-title">

                We're confirming your payment.

            </h1>

            <p id="vp-description"
               class="vp-description">

                Please wait while we securely verify
                your transaction with our payment partner.

            </p>

            <div class="vp-order">

                <div class="vp-order-row">

                    <span class="vp-order-label">
                        Order reference
                    </span>

                    <span class="vp-order-value">
                        {{ $order->order_number }}
                    </span>

                </div>

                <div class="vp-order-row">

                    <span class="vp-order-label">
                        Order total
                    </span>

                    <span class="vp-order-value">
                        ₦{{ number_format($order->total_minor / 100, 2) }}
                    </span>

                </div>

            </div>

            <div id="vp-notice"
                 class="vp-notice">

                Please do not make another payment
                while we confirm your transaction.

                Closing this page will not reverse
                a completed payment.

            </div>

            <div class="vp-status"
                 role="status"
                 aria-live="polite">

                <span class="vp-dot"></span>

                <span id="vp-status-text">
                    Connecting securely to Paystack...
                </span>

            </div>

            <div class="vp-actions">

                <button id="vp-retry"
                        type="button"
                        class="vp-button"
                        hidden>

                    Check payment status

                </button>

                <a id="vp-confirmation"
                   href="{{ route('checkout.confirmation', $order->public_id) }}"
                   class="vp-button"
                   hidden>

                    View order confirmation

                </a>

                <a id="vp-restart"
                   href="{{ route('checkout.index') }}"
                   class="vp-button"
                   hidden>

                    Start a new checkout

                </a>

                <a href="{{ route('account.index') }}"
                   class="vp-button vp-button-outline">

                    Return to my account

                </a>

            </div>

            <noscript>

                <p class="vp-notice">
                    JavaScript is required for automatic
                    payment verification. Please return
                    to your account or enable JavaScript
                    and refresh this page.
                </p>

            </noscript>

        </section>

    </main>

    <footer class="vp-footer">

        Protected by Paystack &nbsp;·&nbsp;
        VTB Secure Checkout

    </footer>

</body>
</html>