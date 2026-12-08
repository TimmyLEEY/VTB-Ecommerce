<?php

namespace App\Http\Controllers;

use App\Enums\OrderStatus;
use App\Models\Address;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use App\Services\OrderService;
use App\Services\PaymentService;
use App\Services\PaymentReferenceService;
use App\Services\PaystackService;
use App\Exceptions\PaystackApiException;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

class CheckoutController extends Controller
{
    public function __construct(
        private readonly OrderService $orderService,
        private readonly PaymentService $paymentService,
        private readonly PaystackService $paystackService,
        private readonly PaymentReferenceService $referenceService
    ) {}

    /*
    |--------------------------------------------------------------------------
    | Checkout Page
    |--------------------------------------------------------------------------
    */

    public function index(
        Request $request
    ): Response|RedirectResponse {

        $user = $this->customer($request);

        /*
         * Resolve expired reservations before checking
         * whether the customer has an outstanding order.
         */

        $pendingOrder = $this->orderService
            ->getOutstandingOrder($user);

        if ($pendingOrder) {

            return redirect()->route(
                'checkout.payment',
                $pendingOrder->public_id
            )->header('Cache-Control', 'no-store');
        }

        $addresses = Address::query()
            ->where('user_id', $user->id)
            ->orderByDesc('is_default')
            ->latest('id')
            ->get();

        $selectedAddress = $addresses->first();

        $preview = null;

        $checkoutError = null;

        if ($selectedAddress) {

            try {

                $preview = $this->orderService
                    ->preview(
                        $user,
                        $selectedAddress->id
                    );

                $this->rememberCheckoutQuote(
                    $request,
                    $user,
                    $preview
                );

            } catch (ValidationException $exception) {

                $checkoutError = collect(
                    $exception->errors()
                )->flatten()->first();
            }
        }

        return response()->view('checkout.index', [

            'customer' => $user,

            'addresses' => $addresses,

            'selectedAddress' => $selectedAddress,

            'preview' => $preview,

            'checkoutError' => $checkoutError,

            'cardEnabled' =>
                $this->paystackService->isCardEnabled(),

            'bankTransferEnabled' => false,

        ])->header('Cache-Control', 'no-store');
    }

    /*
    |--------------------------------------------------------------------------
    | Recalculate Checkout
    |--------------------------------------------------------------------------
    */

    public function preview(
        Request $request
    ): JsonResponse {

        $user = $this->customer($request);

        $validated = $request->validate([

            'address_id' => [
                'required',
                'integer',
                'min:1',
            ],

            'shipping_rate_id' => [
                'nullable',
                'integer',
                'min:1',
            ],

            'customer_note' => [
                'nullable',
                'string',
                'max:500',
            ],

        ]);

        $pendingOrder = $this->orderService
            ->getOutstandingOrder($user);

        if ($pendingOrder) {

            return response()->json([

                'success' => false,

                'message' =>
                    'You have an existing checkout that requires your attention.',

                'redirect_url' => route(
                    'checkout.payment',
                    $pendingOrder->public_id
                ),

            ], 409)->header(
                'Cache-Control',
                'no-store'
            );
        }

        $preview = $this->orderService->preview(

            $user,

            (int) $validated['address_id'],

            isset($validated['shipping_rate_id'])
                ? (int) $validated['shipping_rate_id']
                : null,

            $validated['customer_note'] ?? null

        );

        $this->rememberCheckoutQuote(
            $request,
            $user,
            $preview
        );

        return response()->json([

            'success' => true,

            'checkout' => $preview,

            'server_time' =>
                now()->toIso8601String(),

        ])->header('Cache-Control', 'no-store');
    }

    /*
    |--------------------------------------------------------------------------
    | Create Order
    |--------------------------------------------------------------------------
    */

    public function store(
        Request $request
    ): RedirectResponse {

        $user = $this->customer($request);

        $validated = $request->validate([

            'address_id' => [
                'required',
                'integer',
                'min:1',
            ],

            'checkout_token' => [
                'required',
                'uuid',
            ],

            'checkout_fingerprint' => [
                'required',
                'string',
                'regex:/\A[a-f0-9]{64}\z/',
            ],

            'shipping_rate_id' => [
                'nullable',
                'integer',
                'min:1',
            ],

            'customer_note' => [
                'nullable',
                'string',
                'max:500',
            ],

        ]);

        /*
         * Allow an identical repeated submission to
         * return its original order safely.
         */

        $existingOrder = Order::query()

            ->where('user_id', $user->id)

            ->where(
                'checkout_token',
                strtolower($validated['checkout_token'])
            )

            ->first();

        if ($existingOrder) {

            if (
                !$existingOrder->checkout_fingerprint

                || !hash_equals(
                    $existingOrder->checkout_fingerprint,
                    $validated['checkout_fingerprint']
                )
            ) {

                throw ValidationException::withMessages([

                    'checkout' =>
                        'Invalid checkout session.',

                ]);
            }

            $this->orderService
                ->resolveExpiredOrders($user);

            $existingOrder->refresh();

            if ($existingOrder->isPaid()) {

                return redirect()->route(
                    'checkout.confirmation',
                    $existingOrder->public_id
                );
            }

            if (
                in_array(
                    $existingOrder->status,
                    [
                        OrderStatus::Expired,
                        OrderStatus::Cancelled,
                    ],
                    true
                )
            ) {

                return redirect()->route(
                    'checkout.index'
                )->with(
                    'status',
                    'Your previous checkout has ended. Please review your shopping bag and start again.'
                );
            }

            return redirect()->route(
                'checkout.payment',
                $existingOrder->public_id
            );
        }

        /*
         * Validate the checkout quote against the
         * server-side session.
         */

        $this->validateCheckoutQuote(
            $request,
            $user,
            $validated['checkout_token'],
            $validated['checkout_fingerprint']
        );

        $order = $this->orderService->createOrder(

            $user,

            (int) $validated['address_id'],

            $validated['checkout_token'],

            $validated['checkout_fingerprint'],

            isset($validated['shipping_rate_id'])
                ? (int) $validated['shipping_rate_id']
                : null,

            $validated['customer_note'] ?? null

        );

        $request->session()->forget(
            'vtb_checkout_quote'
        );

        return redirect()->route(

            'checkout.payment',

            $order->public_id

        )->header('Cache-Control', 'no-store');
    }

    /*
    |--------------------------------------------------------------------------
    | Order Payment Page
    |--------------------------------------------------------------------------
    */

    public function payment(
        Request $request,
        string $order
    ): Response|RedirectResponse {

        $user = $this->customer($request);

        $customerOrder = $this->customerOrder(
            $user,
            $order
        );

        /*
         * Release expired reservations where no
         * payment attempt was created.
         */

        $this->orderService
            ->resolveExpiredOrders($user);

        $customerOrder->refresh();

        if ($customerOrder->isPaid()) {

            return redirect()->route(
                'checkout.confirmation',
                $customerOrder->public_id
            );
        }

        $payment = $customerOrder->payments()

            ->where('user_id', $user->id)

            ->orderByDesc('attempt_number')

            ->first();

        /*
         * Safely expired orders without payment
         * attempts must not trap the customer.
         */

        if (
            !$payment

            && in_array(
                $customerOrder->status,
                [
                    OrderStatus::Expired,
                    OrderStatus::Cancelled,
                ],
                true
            )
        ) {

            return redirect()->route(
                'checkout.index'
            )->with(
                'status',
                'Your previous reservation has ended. You can now start a new checkout.'
            );
        }

        /*
         * Existing payment attempts are retained
         * until independently reconciled.
         */

        $requiresReconciliation = $payment !== null

            && (
                $customerOrder->isExpired()

                || $payment->isUnderReview()

                || $payment->provider_status === 'success'

                || (int) $payment->paid_minor > 0

                || $payment->isApplied()
            );

        $customerOrder->load([

            'items',

            'addresses',

        ]);

        $remainingSeconds =
            $this->remainingSeconds($customerOrder);

        $cardEnabled =

            $this->paystackService->isCardEnabled()

            && !$requiresReconciliation

            && $customerOrder->status
                === OrderStatus::AwaitingPayment

            && $remainingSeconds > 0;

        return response()->view('checkout.payment', [

            'order' => $customerOrder,

            'payment' => $payment,

            'cardEnabled' => $cardEnabled,

            'bankTransferEnabled' => false,

            'isTestMode' =>
                $this->paystackService->isTestMode(),

            'remainingSeconds' =>
                $remainingSeconds,

            'serverTime' =>
                now()->toIso8601String(),

            'requiresReconciliation' =>
                $requiresReconciliation,

        ])->header('Cache-Control', 'no-store');
    }

    /*
    |--------------------------------------------------------------------------
    | Initialize Payment
    |--------------------------------------------------------------------------
    */

    public function initialize(
        Request $request,
        string $order
    ): RedirectResponse {

        $user = $this->customer($request);

        $customerOrder = $this->customerOrder(
            $user,
            $order
        );

        $this->orderService
            ->resolveExpiredOrders($user);

        $customerOrder->refresh();

        if ($customerOrder->isPaid()) {

            return redirect()->route(
                'checkout.confirmation',
                $customerOrder->public_id
            );
        }

        $existingPayment = $customerOrder->payments()

            ->where('user_id', $user->id)

            ->orderByDesc('attempt_number')

            ->first();

        /*
         * The server decides whether a reservation
         * has expired, not the customer's device.
         */

        if (
            $customerOrder->isExpired()

            || $customerOrder->status
                !== OrderStatus::AwaitingPayment

            || $this->remainingSeconds(
                $customerOrder
            ) <= 0
        ) {

            if (
                !$existingPayment

                && in_array(
                    $customerOrder->status,
                    [
                        OrderStatus::Expired,
                        OrderStatus::Cancelled,
                    ],
                    true
                )
            ) {

                return redirect()->route(
                    'checkout.index'
                )->with(
                    'status',
                    'Your reservation has expired. Please start a new checkout.'
                );
            }

            return redirect()->route(

                'checkout.payment',

                $customerOrder->public_id

            )->withErrors([

                'payment' =>
                    'This reservation has ended. Any existing payment must be reconciled before proceeding.',

            ]);
        }

        /*
         * Never initiate another payment while
         * verified funds or a review already exist.
         */

        if (
            $existingPayment

            && (
                $existingPayment->isUnderReview()

                || $existingPayment->isApplied()

                || $existingPayment->isSuccessful()

                || $existingPayment->provider_status === 'success'

                || (int) $existingPayment->paid_minor > 0
            )
        ) {

            return redirect()->route(

                'checkout.payment',

                $customerOrder->public_id

            )->withErrors([

                'payment' =>
                    'Your existing payment requires confirmation. Please do not pay again.',

            ]);
        }

        $validated = $request->validate([

            'channel' => [
                'required',
                'in:card',
            ],

        ]);

        $callbackUrl = rtrim(

            config('app.url'),

            '/'

        ) . '/payment/callback';

        try {

            $payment = $this->paymentService
                ->initializePayment(

                    $user,

                    $customerOrder,

                    $validated['channel'],

                    $callbackUrl

                );

        } catch (PaystackApiException $exception) {

            report($exception);

            return redirect()->route(

                'checkout.payment',

                $customerOrder->public_id

            )->withErrors([

                'payment' =>
                    'Payment initialization could not be confirmed. Please check your payment status before trying again.',

            ]);
        }

        /*
         * Refresh the order after contacting Paystack.
         */

        $customerOrder->refresh();

        if ($customerOrder->isPaid()) {

            return redirect()->route(
                'checkout.confirmation',
                $customerOrder->public_id
            );
        }

        /*
         * Only redirect to an eligible and validated
         * Paystack hosted checkout URL.
         */

        if (

            $payment->status->value
                === 'awaiting_payment'

            && !$payment->isUnderReview()

            && !$payment->isApplied()

            && !$payment->isPastExpiry()

            && $payment->hasHostedCheckout()

            && $customerOrder->status
                === OrderStatus::AwaitingPayment

            && $customerOrder->expires_at?->isFuture()

        ) {

            $url = $payment->authorization_url;

            $parts = is_string($url)
                ? parse_url($url)
                : false;

            if (

                is_array($parts)

                && ($parts['scheme'] ?? null)
                    === 'https'

                && ($parts['host'] ?? null)
                    === 'checkout.paystack.com'

                && ($parts['port'] ?? 443)
                    === 443

                && !isset($parts['user'])

                && !isset($parts['pass'])

                && !isset($parts['fragment'])

            ) {

                return redirect()->away($url);
            }
        }

        return redirect()->route(

            'checkout.payment',

            $customerOrder->public_id

        )->with(

            'status',

            'Your payment is awaiting confirmation. Please do not create another payment.'

        );
    }

    /*
    |--------------------------------------------------------------------------
    | Paystack Browser Callback
    |--------------------------------------------------------------------------
    */

    public function callback(
        Request $request
    ): RedirectResponse {

        $user = $this->customer($request);

        $reference = $request->query('reference')
            ?? $request->query('trxref');

        abort_unless(

            is_string($reference)

            && $this->referenceService
                ->isValidReference($reference),

            404

        );

        $payment = Payment::query()

            ->where('user_id', $user->id)

            ->where('reference', $reference)

            ->firstOrFail();

        $order = Order::query()

            ->where('user_id', $user->id)

            ->whereKey($payment->order_id)

            ->firstOrFail();

        if ($order->isPaid()) {

            return redirect()->route(
                'checkout.confirmation',
                $order->public_id
            );
        }

        /*
         * A browser callback is not proof of payment.
         *
         * The frontend must call the protected
         * verification endpoint.
         *
         * This redirect will be moved to the dedicated
         * processing page in the next implementation.
         */

        return redirect()->route(

            'checkout.payment',

            $order->public_id

        )->with(

            'verify_payment',

            true

        )->header('Cache-Control', 'no-store');
    }

    /*
    |--------------------------------------------------------------------------
    | Independently Verify Payment
    |--------------------------------------------------------------------------
    */

    public function verify(
        Request $request,
        string $order
    ): JsonResponse {

        $user = $this->customer($request);

        $customerOrder = $this->customerOrder(
            $user,
            $order
        );

        $payment = $customerOrder->payments()

            ->where('user_id', $user->id)

            ->orderByDesc('attempt_number')

            ->first();

        /*
         * An already confirmed order does not
         * require another Paystack API request.
         */

        if ($customerOrder->isPaid()) {

            return response()->json(

                $this->paymentResponse(
                    $customerOrder,
                    $payment
                )

            )->header('Cache-Control', 'no-store');
        }

        if (!$payment) {

            $this->orderService
                ->resolveExpiredOrders($user);

            $customerOrder->refresh();

            return response()->json(

                $this->paymentResponse(
                    $customerOrder,
                    null
                )

            )->header('Cache-Control', 'no-store');
        }

        /*
         * Verification remains available after
         * reservation expiry because a customer
         * may have already completed payment.
         */

        try {

            $payment = $this->paymentService
                ->verifyPayment($payment);

        } catch (PaystackApiException $exception) {

            report($exception);

            return response()->json([

                'success' => false,

                'message' =>
                    'Payment confirmation is temporarily unavailable. Please check again shortly.',

                'server_time' =>
                    now()->toIso8601String(),

            ], 503)->header(
                'Cache-Control',
                'no-store'
            );
        }

        $customerOrder->refresh();

        return response()->json(

            $this->paymentResponse(

                $customerOrder,

                $payment

            )

        )->header('Cache-Control', 'no-store');
    }

    /*
    |--------------------------------------------------------------------------
    | Read Local Payment Status
    |--------------------------------------------------------------------------
    */

    public function status(
        Request $request,
        string $order
    ): JsonResponse {

        $user = $this->customer($request);

        $customerOrder = $this->customerOrder(
            $user,
            $order
        );

        if (
            $customerOrder->status
                === OrderStatus::AwaitingPayment

            && $customerOrder->isExpired()
        ) {

            $this->orderService
                ->resolveExpiredOrders($user);

            $customerOrder->refresh();
        }

        $payment = $customerOrder->payments()

            ->where('user_id', $user->id)

            ->orderByDesc('attempt_number')

            ->first();

        return response()->json(

            $this->paymentResponse(

                $customerOrder,

                $payment

            )

        )->header('Cache-Control', 'no-store');
    }

    /*
    |--------------------------------------------------------------------------
    | Order Confirmation
    |--------------------------------------------------------------------------
    */

    public function confirmation(
        Request $request,
        string $order
    ): Response|RedirectResponse {

        $user = $this->customer($request);

        $customerOrder = $this->customerOrder(
            $user,
            $order
        );

        if (!$customerOrder->isPaid()) {

            return redirect()->route(

                'checkout.payment',

                $customerOrder->public_id

            );
        }

        $customerOrder->load([

            'items',

            'addresses',

        ]);

        return response()->view(
            'checkout.confirmation',
            [
                'order' => $customerOrder,
            ]
        )->header('Cache-Control', 'no-store');
    }

    /*
    |--------------------------------------------------------------------------
    | Payment Response
    |--------------------------------------------------------------------------
    */

    private function paymentResponse(
        Order $order,
        ?Payment $payment
    ): array {

        $confirmed = $order->isPaid();

        $expired = $order->isExpired();

        $requiresReview = !$confirmed

            && ($payment?->isUnderReview() ?? false);

        $requiresReconciliation = !$confirmed

            && $payment !== null

            && (
                $expired

                || $requiresReview

                || $payment->provider_status === 'success'

                || (int) $payment->paid_minor > 0

                || $payment->isApplied()
            );

        $canRestartCheckout = !$confirmed

            && $payment === null

            && in_array(
                $order->status,
                [
                    OrderStatus::Expired,
                    OrderStatus::Cancelled,
                ],
                true
            );

        $remainingSeconds =
            $this->remainingSeconds($order);

        $canPay = !$confirmed

            && !$expired

            && !$requiresReconciliation

            && $order->status
                === OrderStatus::AwaitingPayment

            && $remainingSeconds > 0

            && $this->paystackService->isCardEnabled()

            && (
                $payment === null

                || (
                    $payment->status->value
                        === 'awaiting_payment'

                    && $payment->requested_channel
                        === 'card'

                    && $payment->hasHostedCheckout()

                    && !$payment->isPastExpiry()
                )
            );

        $message = match (true) {

            $confirmed =>

                'Your order has been confirmed successfully.',

            $requiresReview =>

                'Your payment requires additional confirmation. Please do not pay again.',

            $canRestartCheckout =>

                'Your previous reservation has ended. You can now start a new checkout.',

            $requiresReconciliation =>

                'We are checking your existing payment. Please do not make another payment.',

            $expired =>

                'Your reservation has expired and requires resolution.',

            $payment === null =>

                'Your order is awaiting payment.',

            default =>

                'We are awaiting payment confirmation.',

        };

        $redirectUrl = match (true) {

            $confirmed => route(

                'checkout.confirmation',

                $order->public_id

            ),

            $canRestartCheckout => route(
                'checkout.index'
            ),

            default => null,

        };

        return [

            'success' => true,

            'order_number' =>
                $order->order_number,

            'order_status' =>
                $order->status->value,

            'order_payment_status' =>
                $order->payment_status->value,

            'payment_status' =>
                $payment?->status->value,

            'provider_status' =>
                $payment?->provider_status,

            'payment_verified' =>
                $payment?->isVerified() ?? false,

            'payment_applied' =>
                $payment?->isApplied() ?? false,

            'requires_review' =>
                $requiresReview,

            'requires_reconciliation' =>
                $requiresReconciliation,

            'confirmed' =>
                $confirmed,

            'expired' =>
                $expired,

            'can_pay' =>
                $canPay,

            'can_restart_checkout' =>
                $canRestartCheckout,

            'total_minor' =>
                (int) $order->total_minor,

            'paid_minor' =>
                (int) $order->paid_minor,

            'currency' =>
                $order->currency,

            'server_time' =>
                now()->toIso8601String(),

            'server_timestamp' =>
                now()->getTimestamp(),

            'expires_at' =>
                $order->expires_at?->toIso8601String(),

            'remaining_seconds' =>
                $remainingSeconds,

            'message' =>
                $message,

            'redirect_url' =>
                $redirectUrl,

        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Server-Controlled Reservation Countdown
    |--------------------------------------------------------------------------
    */

    private function remainingSeconds(
        Order $order
    ): int {

        if (
            !$order->expires_at

            || $order->status
                !== OrderStatus::AwaitingPayment
        ) {
            return 0;
        }

        return max(

            0,

            $order->expires_at->getTimestamp()
                - now()->getTimestamp()

        );
    }

    /*
    |--------------------------------------------------------------------------
    | Remember Server-Side Checkout Quote
    |--------------------------------------------------------------------------
    */

    private function rememberCheckoutQuote(
        Request $request,
        User $user,
        array $preview
    ): void {

        $request->session()->put(

            'vtb_checkout_quote',

            [

                'user_id' =>
                    (int) $user->id,

                'token' =>
                    $preview['checkout_token'],

                'fingerprint' =>
                    $preview['checkout_fingerprint'],

                'expires_at' =>
                    now()->addMinutes(30)->getTimestamp(),

            ]

        );
    }

    /*
    |--------------------------------------------------------------------------
    | Validate Server-Side Checkout Quote
    |--------------------------------------------------------------------------
    */

    private function validateCheckoutQuote(
        Request $request,
        User $user,
        string $token,
        string $fingerprint
    ): void {

        $quote = $request->session()->get(
            'vtb_checkout_quote'
        );

        if (

            !is_array($quote)

            || (int) ($quote['user_id'] ?? 0)
                !== (int) $user->id

            || (int) ($quote['expires_at'] ?? 0)
                <= now()->getTimestamp()

            || !is_string($quote['token'] ?? null)

            || !is_string($quote['fingerprint'] ?? null)

            || !hash_equals(
                $quote['token'],
                $token
            )

            || !hash_equals(
                $quote['fingerprint'],
                $fingerprint
            )

        ) {

            throw ValidationException::withMessages([

                'checkout' =>
                    'Your checkout information has expired or changed. Please refresh checkout and review your order.',

            ]);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Customer Authorization
    |--------------------------------------------------------------------------
    */

    private function customer(
        Request $request
    ): User {

        $user = $request->user();

        abort_unless(

            $user instanceof User

            && $user->isCustomer()

            && $user->isActive()

            && $user->hasVerifiedEmail(),

            403

        );

        return $user;
    }

    /*
    |--------------------------------------------------------------------------
    | Customer Order Ownership
    |--------------------------------------------------------------------------
    */

    private function customerOrder(
        User $user,
        string $publicId
    ): Order {

        return Order::query()

            ->where('user_id', $user->id)

            ->where('public_id', $publicId)

            ->firstOrFail();
    }
}