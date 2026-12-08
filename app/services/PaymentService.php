<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\PaymentTransactionStatus;
use App\Enums\FulfillmentStatus;
use App\Exceptions\PaystackApiException;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use LogicException;
use Throwable;

class PaymentService
{
    public function __construct(
        private readonly PaystackService $paystackService,
        private readonly PaymentReferenceService $referenceService,
        private readonly InventoryService $inventoryService,
        private readonly OrderStatusService $orderStatusService
    ) {}

    /*
    |--------------------------------------------------------------------------
    | Initialize Payment
    |--------------------------------------------------------------------------
    */

    public function initializePayment(
        User $user,
        Order $order,
        string $channel,
        string $callbackUrl
    ): Payment {

        if (DB::transactionLevel() !== 0) {
            throw new LogicException(
                'Payment initialization cannot run inside an existing transaction.'
            );
        }

        $this->assertChannelAvailable($channel);

        $result = DB::transaction(function () use (
            $user,
            $order,
            $channel
        ) {

            $customer = $this->lockCustomer($user);

            $lockedOrder = Order::query()
                ->whereKey($order->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ((int) $lockedOrder->user_id !== (int) $customer->id) {
                throw new AuthorizationException(
                    'You cannot pay for this order.'
                );
            }

            if (
                $lockedOrder->status !== OrderStatus::AwaitingPayment
                || $lockedOrder->fulfillment_status !== FulfillmentStatus::Unfulfilled
                || (int) $lockedOrder->paid_minor !== 0
                || (int) $lockedOrder->refunded_minor !== 0
                || !$lockedOrder->expires_at
                || !$lockedOrder->expires_at->isFuture()
                || $lockedOrder->total_minor <= 0
                || $lockedOrder->currency !== $this->paystackService->getCurrency()
            ) {
                $this->fail(
                    'This order is not eligible for payment.'
                );
            }

            $payments = Payment::query()
                ->where('order_id', $lockedOrder->id)
                ->orderBy('attempt_number')
                ->lockForUpdate()
                ->get();

            foreach ($payments as $payment) {

                if (
                    $payment->provider !== 'paystack'
                    || $payment->environment !== $this->paystackService->getEnvironment()
                    || $payment->merchant_account !== $this->paystackService->getMerchantAccount()
                ) {
                    $this->fail(
                        'This order requires payment reconciliation.'
                    );
                }

                if (
                    $payment->isApplied()
                    || $payment->isSuccessful()
                    || $payment->paid_minor > 0
                    || $payment->isUnderReview()
                ) {
                    $this->fail(
                        'An existing payment requires confirmation or review.'
                    );
                }
            }

            if ($payments->count() > 1) {
                $this->fail(
                    'Multiple payment attempts require reconciliation.'
                );
            }

            $existingPayment = $payments->first();

            if ($existingPayment) {

                if (
                    !$existingPayment->isInProgress()
                    || $existingPayment->requested_channel !== $channel
                    || $existingPayment->isPastExpiry()
                ) {
                    $this->fail(
                        'Your previous payment must be reconciled before another attempt.'
                    );
                }
            }

            /*
            |--------------------------------------------------------------------------
            | Validate Reserved Inventory
            |--------------------------------------------------------------------------
            */

            $items = $lockedOrder->items()
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $reservations = $lockedOrder
                ->inventoryReservations()
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if (
                $items->isEmpty()
                || $items->count() !== $reservations->count()
            ) {
                $this->fail(
                    'Your inventory reservation is incomplete.'
                );
            }

            $reservationsByItem = $reservations
                ->keyBy('order_item_id');

            foreach ($items as $item) {

                $reservation = $reservationsByItem
                    ->get($item->id);

                if (
                    !$reservation
                    || !$reservation->isActive()
                    || !$reservation->expires_at
                    || $reservation->isPastExpiry()
                    || (int) $reservation->quantity !== (int) $item->quantity
                    || (int) $reservation->product_variant_id !== (int) $item->product_variant_id
                ) {
                    $this->fail(
                        'Your reserved products are no longer available.'
                    );
                }
            }

            if ($existingPayment) {

                return [
                    'payment' => $existingPayment,
                    'created' => false,
                ];
            }

            if (
                !in_array(
                    $lockedOrder->payment_status,
                    [
                        PaymentStatus::Unpaid,
                        PaymentStatus::Failed,
                    ],
                    true
                )
            ) {
                $this->fail(
                    'This order has an unresolved payment status.'
                );
            }

            $remainingSeconds =
                $lockedOrder->expires_at->getTimestamp()
                - now()->getTimestamp();

            if (
                $channel === 'bank_transfer'
                && $remainingSeconds < 1020
            ) {
                $this->fail(
                    'There is insufficient time remaining for a bank transfer.'
                );
            }

            if ($remainingSeconds < 60) {
                $this->fail(
                    'Your payment reservation is about to expire.'
                );
            }

            $maximumAttempts = (int) config(
                'payments.attempts.maximum_per_order',
                5
            );

            $attemptNumber =
                (int) $payments->max('attempt_number') + 1;

            if (
                $maximumAttempts < 1
                || $attemptNumber > $maximumAttempts
            ) {
                $this->fail(
                    'The maximum payment attempts have been reached.'
                );
            }

            /*
            |--------------------------------------------------------------------------
            | Create Payment Attempt
            |--------------------------------------------------------------------------
            */

            $payment = new Payment();

            $payment->forceFill([

                'public_id' =>
                    $this->referenceService->generatePublicId(),

                'order_id' => $lockedOrder->id,

                'user_id' => $customer->id,

                'reference' =>
                    $this->referenceService
                        ->generatePaymentReference($attemptNumber),

                'attempt_number' => $attemptNumber,

                'provider' => 'paystack',

                'environment' =>
                    $this->paystackService->getEnvironment(),

                'merchant_account' =>
                    $this->paystackService->getMerchantAccount(),

                'requested_channel' => $channel,

                'customer_name' => $lockedOrder->customer_name,

                'customer_email' => $lockedOrder->customer_email,

                'customer_phone' => $lockedOrder->customer_phone,

                'currency' => $lockedOrder->currency,

                'amount_minor' => $lockedOrder->total_minor,

                'paid_minor' => 0,

                'refunded_minor' => 0,

                'status' => PaymentTransactionStatus::Initializing,

                'requires_review' => false,

                'initialization_started_at' => now(),

                'expires_at' => $lockedOrder->expires_at,

                'next_verification_at' => now()->addMinutes(2),

            ]);

            $payment->saveOrFail();

            $lockedOrder->payment_status = PaymentStatus::Pending;

            $lockedOrder->saveOrFail();

            $this->recordEvent(
                payment: $payment,
                eventType: 'payment_initialization_started',
                operationIdentifier: $payment->reference,
                title: 'Payment initialization started',
                newStatus: PaymentTransactionStatus::Initializing,
                customerMessage: 'Your secure payment is being prepared.',
                customerVisible: true
            );

            return [
                'payment' => $payment,
                'created' => true,
            ];

        }, 3);

        $payment = $result['payment'];

        if (!$result['created']) {
            return $payment;
        }

        /*
        |--------------------------------------------------------------------------
        | Contact Paystack Outside Database Transaction
        |--------------------------------------------------------------------------
        */

        try {

            $gatewayData = match ($channel) {

                'card' =>
                    $this->paystackService->initializeCardPayment(
                        $payment->customer_email,
                        (int) $payment->amount_minor,
                        $payment->reference,
                        $callbackUrl
                    ),

                'bank_transfer' =>
                    $this->paystackService->initializeBankTransfer(
                        $payment->customer_email,
                        (int) $payment->amount_minor,
                        $payment->reference,
                        $payment->expires_at
                    ),

                default =>
                    throw new LogicException(
                        'Unsupported payment channel.'
                    ),

            };

            return $this->completeInitialization(
                $payment,
                $gatewayData
            );

        } catch (PaystackApiException $exception) {

            $this->markInitializationUncertain($payment);

            throw $exception;

        } catch (Throwable $exception) {

            $this->markInitializationUncertain($payment);

            report($exception);

            throw new LogicException(
                'Payment initialization could not be completed safely.'
            );
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Complete Payment Initialization
    |--------------------------------------------------------------------------
    */

    private function completeInitialization(
        Payment $payment,
        array $gatewayData
    ): Payment {

        return DB::transaction(function () use (
            $payment,
            $gatewayData
        ) {

            $order = Order::query()
                ->whereKey($payment->order_id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedPayment = Payment::query()
                ->whereKey($payment->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (
                $lockedPayment->status
                !== PaymentTransactionStatus::Initializing
            ) {
                return $lockedPayment;
            }

            if (
                $order->status !== OrderStatus::AwaitingPayment
                || $order->payment_status !== PaymentStatus::Pending
                || (int) $order->paid_minor !== 0
                || !$order->expires_at?->isFuture()
                || !$lockedPayment->expires_at?->isFuture()
                || ($gatewayData['reference'] ?? null) !== $lockedPayment->reference
            ) {
                return $this->setUncertainState(
                    $lockedPayment
                );
            }

            if ($lockedPayment->requested_channel === 'card') {

                if (
                    empty($gatewayData['authorization_url'])
                    || empty($gatewayData['access_code'])
                ) {
                    return $this->setUncertainState(
                        $lockedPayment
                    );
                }

                $lockedPayment->authorization_url =
                    $gatewayData['authorization_url'];

                $lockedPayment->access_code =
                    $gatewayData['access_code'];

                $lockedPayment->status =
                    PaymentTransactionStatus::AwaitingPayment;

            } elseif (
                $lockedPayment->requested_channel === 'bank_transfer'
            ) {

                $lockedPayment->provider_status =
                    $gatewayData['provider_status'] ?? null;

                if (
                    $lockedPayment->provider_status
                    !== 'pending_bank_transfer'
                ) {
                    return $this->setUncertainState(
                        $lockedPayment
                    );
                }

                $lockedPayment->transfer_account_number =
                    $gatewayData['transfer_account_number'] ?? null;

                $lockedPayment->transfer_account_name =
                    $gatewayData['transfer_account_name'] ?? null;

                $lockedPayment->transfer_bank_name =
                    $gatewayData['transfer_bank_name'] ?? null;

                $lockedPayment->transfer_expires_at =
                    $gatewayData['transfer_expires_at'] ?? null;

                if (
                    !$lockedPayment->transfer_account_number
                    || !$lockedPayment->transfer_account_name
                    || !$lockedPayment->transfer_bank_name
                    || !$lockedPayment->transfer_expires_at?->isFuture()
                    || $lockedPayment->transfer_expires_at->gt(
                        $lockedPayment->expires_at
                    )
                ) {
                    return $this->setUncertainState(
                        $lockedPayment
                    );
                }

                $lockedPayment->status =
                    PaymentTransactionStatus::AwaitingPayment;

            } else {

                return $this->setUncertainState(
                    $lockedPayment
                );
            }

            $lockedPayment->initialized_at = now();

            $lockedPayment->next_verification_at =
                now()->addSeconds(30);

            $lockedPayment->saveOrFail();

            $this->recordEvent(
                payment: $lockedPayment,
                eventType: 'payment_initialized',
                operationIdentifier: $lockedPayment->reference,
                title: 'Payment initialized',
                previousStatus: PaymentTransactionStatus::Initializing,
                newStatus: PaymentTransactionStatus::AwaitingPayment,
                customerMessage: 'Your payment is ready.',
                customerVisible: true
            );

            return $lockedPayment->refresh();

        }, 3);
    }

    /*
    |--------------------------------------------------------------------------
    | Handle Uncertain Initialization
    |--------------------------------------------------------------------------
    */

    private function markInitializationUncertain(
        Payment $payment
    ): Payment {

        return DB::transaction(function () use ($payment) {

            Order::query()
                ->whereKey($payment->order_id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedPayment = Payment::query()
                ->whereKey($payment->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (
                $lockedPayment->status
                !== PaymentTransactionStatus::Initializing
            ) {
                return $lockedPayment;
            }

            return $this->setUncertainState(
                $lockedPayment
            );

        }, 3);
    }

    private function setUncertainState(
        Payment $payment
    ): Payment {

        if (DB::transactionLevel() === 0) {
            throw new LogicException(
                'Payment state changes require a transaction.'
            );
        }

        $previousStatus = $payment->status;

        $payment->status =
            PaymentTransactionStatus::InitializationUnknown;

        $payment->requires_review = true;

        $payment->review_reason =
            'Payment initialization outcome requires reconciliation.';

        $payment->authorization_url = null;

        $payment->access_code = null;

        $payment->transfer_account_number = null;

        $payment->transfer_account_name = null;

        $payment->transfer_bank_name = null;

        $payment->transfer_expires_at = null;

        $payment->next_verification_at =
            now()->addSeconds(30);

        $payment->saveOrFail();

        $this->recordEvent(
            payment: $payment,
            eventType: 'payment_initialization_uncertain',
            operationIdentifier: $payment->reference,
            title: 'Payment initialization requires review',
            previousStatus: $previousStatus,
            newStatus: PaymentTransactionStatus::InitializationUnknown,
            customerMessage: 'We are checking your payment status. Please do not attempt another payment yet.',
            customerVisible: true
        );

        return $payment->refresh();
    }

    /*
    |--------------------------------------------------------------------------
    | Independently Verify Payment
    |--------------------------------------------------------------------------
    */

    public function verifyPayment(
        Payment $payment
    ): Payment {

        if (DB::transactionLevel() !== 0) {
            throw new LogicException(
                'External payment verification cannot run inside a database transaction.'
            );
        }

        $freshPayment = Payment::query()
            ->whereKey($payment->id)
            ->firstOrFail();

        if (
            $freshPayment->provider !== 'paystack'
            || $freshPayment->environment !==
                $this->paystackService->getEnvironment()
            || $freshPayment->merchant_account !==
                $this->paystackService->getMerchantAccount()
        ) {
            $this->fail(
                'Payment merchant configuration does not match.'
            );
        }

        if ($freshPayment->isApplied()) {
            return $freshPayment;
        }

        $lockKey = 'vtb:payment:verification:' . hash(
            'sha256',
            $freshPayment->provider . '|'
            . $freshPayment->environment . '|'
            . $freshPayment->merchant_account . '|'
            . $freshPayment->reference
        );

        $lock = \Illuminate\Support\Facades\Cache::lock(
            $lockKey,
            180
        );

        if (!$lock->get()) {
            return $freshPayment->refresh();
        }

        try {

            return $this->verifyPaymentUnderLock(
                $freshPayment
            );

        } finally {

            $lock->release();
        }
    }

    private function verifyPaymentUnderLock(
        Payment $payment
    ): Payment {

        if (DB::transactionLevel() !== 0) {
            throw new LogicException(
                'External payment verification cannot run inside a database transaction.'
            );
        }

        $payment = Payment::query()
            ->whereKey($payment->id)
            ->firstOrFail();

        if (
            $payment->provider !== 'paystack'
            || $payment->environment !== $this->paystackService->getEnvironment()
            || $payment->merchant_account !== $this->paystackService->getMerchantAccount()
        ) {
            $this->fail(
                'Payment merchant configuration does not match.'
            );
        }

        if ($payment->isApplied()) {
            return $payment;
        }

        /*
         * Never trust payment status or timestamps
         * submitted by the customer's browser.
         */

       $maximumAttempts = max(
    1,
    min(
        100,
        (int) config(
            'payments.reconciliation.maximum_automatic_attempts',
            20
        )
    )
);

if (
    (int) $payment->verification_attempts >= $maximumAttempts
) {
    return $payment;
}

if (
    $payment->isUnderReview()

    && !$this->canRecoverTimingReview($payment)

    && !$this->canRecoverInitializationReview($payment)
) {
    return $payment;
}

$verified = $this->paystackService
    ->verifyTransaction($payment->reference);

        return $this->applyVerificationResult(
            $payment,
            $verified
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Apply Verified Payment
    |--------------------------------------------------------------------------
    */

    private function applyVerificationResult(
        Payment $payment,
        array $verified
    ): Payment {

        return DB::transaction(function () use (
            $payment,
            $verified
        ) {

            $order = Order::query()
                ->whereKey($payment->order_id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedPayment = Payment::query()
                ->whereKey($payment->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedPayment->isApplied()) {
                return $lockedPayment;
            }

            if (
                (int) $lockedPayment->order_id !== (int) $order->id
                || (int) $lockedPayment->user_id !== (int) $order->user_id
                || $lockedPayment->provider !== 'paystack'
                || $lockedPayment->environment !== $this->paystackService->getEnvironment()
                || $lockedPayment->merchant_account !== $this->paystackService->getMerchantAccount()
            ) {
                throw new LogicException(
                    'Payment configuration or ownership mismatch.'
                );
            }

            $previousPaymentStatus =
                $lockedPayment->status;

            $lockedPayment->last_verification_at = now();

            $lockedPayment->verification_attempts =
                (int) $lockedPayment->verification_attempts + 1;

            $lockedPayment->last_verification_error = null;

            /*
            |--------------------------------------------------------------------------
            | Validate Gateway Identity
            |--------------------------------------------------------------------------
            */

            if (
                ($verified['reference'] ?? null) !== $lockedPayment->reference
                || ($verified['environment'] ?? null) !== $lockedPayment->environment
                || ($verified['merchant_account'] ?? null) !== $lockedPayment->merchant_account
            ) {
                return $this->flagPaymentForReview(
                    $lockedPayment,
                    'Gateway transaction identity mismatch.'
                );
            }

            /*
            |--------------------------------------------------------------------------
            | Handle Unsuccessful or Pending Payments
            |--------------------------------------------------------------------------
            */

            if (
                ($verified['is_successful'] ?? false) !== true
                || ($verified['provider_status'] ?? null) !== 'success'
            ) {

                /*
                 * Never downgrade previously verified funds
                 * based on an unsuccessful response.
                 */

                if (
                    $lockedPayment->provider_status !== 'success'
                    && (int) $lockedPayment->paid_minor === 0
                ) {

                    $lockedPayment->provider_status =
                        $verified['provider_status'] ?? null;
                }

                if (!$lockedPayment->isUnderReview()) {

                    $lockedPayment->next_verification_at =
                        now()->addMinutes(2);
                }

                $lockedPayment->saveOrFail();

                return $lockedPayment->refresh();
            }

            $lockedPayment->provider_status = 'success';

            /*
            |--------------------------------------------------------------------------
            | Validate Provider Transaction Identifier
            |--------------------------------------------------------------------------
            */

            $providerTransactionId =
                $verified['provider_transaction_id'] ?? null;

            if (
                !is_string($providerTransactionId)
                || !preg_match(
                    '/\A[1-9][0-9]{0,19}\z/',
                    $providerTransactionId
                )
            ) {
                return $this->flagPaymentForReview(
                    $lockedPayment,
                    'Invalid provider transaction identifier.'
                );
            }

            if (
                $lockedPayment->provider_transaction_id !== null
                && (string) $lockedPayment->provider_transaction_id !== $providerTransactionId
            ) {
                return $this->flagPaymentForReview(
                    $lockedPayment,
                    'Provider transaction identifier changed.'
                );
            }

            $duplicateTransaction = Payment::query()
                ->where('provider', $lockedPayment->provider)
                ->where('environment', $lockedPayment->environment)
                ->where('merchant_account', $lockedPayment->merchant_account)
                ->where('provider_transaction_id', $providerTransactionId)
                ->where('id', '!=', $lockedPayment->id)
                ->exists();

            if ($duplicateTransaction) {

                return $this->flagPaymentForReview(
                    $lockedPayment,
                    'Duplicate provider transaction detected.'
                );
            }

            /*
            |--------------------------------------------------------------------------
            | Validate Currency
            |--------------------------------------------------------------------------
            */

            if (
                ($verified['currency'] ?? null) !== $lockedPayment->currency
                || $lockedPayment->currency !== $order->currency
            ) {
                return $this->flagPaymentForReview(
                    $lockedPayment,
                    'Payment currency mismatch.'
                );
            }

            /*
            |--------------------------------------------------------------------------
            | Validate Received Amount
            |--------------------------------------------------------------------------
            */

            $receivedAmount =
                $verified['amount_minor'] ?? null;

            if (
                !is_int($receivedAmount)
                || $receivedAmount <= 0
            ) {
                return $this->flagPaymentForReview(
                    $lockedPayment,
                    'Invalid received payment amount.'
                );
            }

            /*
            |--------------------------------------------------------------------------
            | Normalize Paystack Payment Timestamp
            |--------------------------------------------------------------------------
            */

            if (empty($verified['paid_at'])) {

                return $this->flagPaymentForReview(
                    $lockedPayment,
                    'Verified payment timestamp is missing.'
                );
            }

            try {

                $rawPaidAt = $verified['paid_at'];

                if (
                    !is_string($rawPaidAt)
                    || !preg_match(
                        '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:\d{2})$/',
                        $rawPaidAt
                    )
                ) {
                    throw new LogicException(
                        'Invalid payment timestamp format.'
                    );
                }

                $paidAt = Carbon::parse($rawPaidAt)
                    ->setTimezone(
                        config('app.timezone', 'UTC')
                    );

            } catch (Throwable $exception) {

                return $this->flagPaymentForReview(
                    $lockedPayment,
                    'Invalid verified payment timestamp.'
                );
            }

            /*
            |--------------------------------------------------------------------------
            | Preserve Verified Financial Information
            |--------------------------------------------------------------------------
            */

            if (
                (int) $lockedPayment->paid_minor > 0
                && (int) $lockedPayment->paid_minor !== $receivedAmount
            ) {
                return $this->flagPaymentForReview(
                    $lockedPayment,
                    'Previously verified payment amount changed.'
                );
            }

            $lockedPayment->provider_transaction_id =
                $providerTransactionId;

            $lockedPayment->paid_minor =
                $receivedAmount;

            $lockedPayment->fee_minor =
                $verified['fee_minor'] ?? null;

            $lockedPayment->channel =
                $verified['channel'] ?? null;

            $lockedPayment->paid_at =
                $paidAt;

            $lockedPayment->verified_at ??= now();

            /*
            |--------------------------------------------------------------------------
            | Validate Exact Payment Amount
            |--------------------------------------------------------------------------
            */

            if (
                $receivedAmount < (int) $lockedPayment->amount_minor
            ) {
                return $this->flagPaymentForReview(
                    $lockedPayment,
                    'Payment underpayment detected.'
                );
            }

            if (
                $receivedAmount > (int) $lockedPayment->amount_minor
            ) {
                return $this->flagPaymentForReview(
                    $lockedPayment,
                    'Payment overpayment detected.'
                );
            }

            $requestedAmount =
                $verified['requested_amount_minor'] ?? null;

            if (
                (int) $lockedPayment->amount_minor !== (int) $order->total_minor
                || (
                    $requestedAmount !== null
                    && $requestedAmount !== (int) $lockedPayment->amount_minor
                )
            ) {
                return $this->flagPaymentForReview(
                    $lockedPayment,
                    'Payment amount does not match order total.'
                );
            }

            if (
                $lockedPayment->channel !== $lockedPayment->requested_channel
            ) {
                return $this->flagPaymentForReview(
                    $lockedPayment,
                    'Unexpected payment channel.'
                );
            }

            /*
            |--------------------------------------------------------------------------
            | Prevent Duplicate Order Payments
            |--------------------------------------------------------------------------
            */

            $alreadyApplied = Payment::query()
                ->where('order_id', $order->id)
                ->where('id', '!=', $lockedPayment->id)
                ->whereNotNull('applied_at')
                ->exists();

            if (
                $alreadyApplied
                || (int) $order->paid_minor > 0
            ) {
                return $this->flagPaymentForReview(
                    $lockedPayment,
                    'Another payment has already been applied to this order.'
                );
            }

            /*
            |--------------------------------------------------------------------------
            | Validate Order Eligibility
            |--------------------------------------------------------------------------
            */

            if (
                $order->status !== OrderStatus::AwaitingPayment
                || $order->fulfillment_status !== FulfillmentStatus::Unfulfilled
                || !in_array(
                    $order->payment_status,
                    [
                        PaymentStatus::Unpaid,
                        PaymentStatus::Pending,
                        PaymentStatus::Failed,
                    ],
                    true
                )
                || (int) $order->refunded_minor !== 0
                || (int) $lockedPayment->refunded_minor !== 0
            ) {
                return $this->flagPaymentForReview(
                    $lockedPayment,
                    'Order is no longer eligible for automatic payment application.'
                );
            }

            /*
            |--------------------------------------------------------------------------
            | Validate Actual Payment Time
            |--------------------------------------------------------------------------
            |
            | The customer's device clock is never used.
            |
            | A payment made before reservation expiry may be
            | confirmed later if its inventory is still reserved.
         /*
|--------------------------------------------------------------------------
| Validate Actual Payment Time
|--------------------------------------------------------------------------
|
| Allow a bounded clock difference between the application
| server and the payment provider.
|
| Order, payment and inventory expiry remain strict.
|
*/

$futureClockSkew = max(
    0,
    min(
        300,
        (int) config(
            'payments.verification.future_clock_skew_seconds',
            120
        )
    )
);

$initializationClockSkew = max(
    0,
    min(
        120,
        (int) config(
            'payments.verification.initialization_clock_skew_seconds',
            60
        )
    )
);

$verificationTime = now();

if (
    !$order->expires_at

    || !$lockedPayment->expires_at

    || !$lockedPayment->initialization_started_at

    || $paidAt->greaterThanOrEqualTo(
        $order->expires_at
    )

    || $paidAt->greaterThanOrEqualTo(
        $lockedPayment->expires_at
    )

    || $paidAt->lt(
        $lockedPayment->initialization_started_at
            ->copy()
            ->subSeconds($initializationClockSkew)
    )

    || $paidAt->gt(
        $verificationTime
            ->copy()
            ->addSeconds($futureClockSkew)
    )
) {

    return $this->flagPaymentForReview(
        $lockedPayment,
        'Payment timing requires manual reconciliation.'
    );

}

            /*
            |--------------------------------------------------------------------------
            | Recover Previously Flagged Timing Reviews
            |--------------------------------------------------------------------------
            */

          if (
    $lockedPayment->isUnderReview()

    && !$this->canRecoverTimingReview(
        $lockedPayment
    )

    && !$this->canRecoverInitializationReview(
        $lockedPayment
    )
) {
                return $this->flagPaymentForReview(
                    $lockedPayment,
                    'Previously flagged payment requires reconciliation.'
                );
            }

            /*
             * Do not automatically apply transactions that
             * have entered another terminal financial state.
             */

            if (
                !in_array(
                    $lockedPayment->status,
                 [
    PaymentTransactionStatus::Initializing,
    PaymentTransactionStatus::InitializationUnknown,
    PaymentTransactionStatus::AwaitingPayment,
    PaymentTransactionStatus::Pending,
    PaymentTransactionStatus::Processing,
    PaymentTransactionStatus::ReviewRequired,
],
                    true
                )
            ) {
                return $this->flagPaymentForReview(
                    $lockedPayment,
                    'Payment state requires manual reconciliation.'
                );
            }

            /*
            |--------------------------------------------------------------------------
            | Validate Reserved Inventory Again
            |--------------------------------------------------------------------------
            */

            $items = $order->items()
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $reservations = $order->inventoryReservations()
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if (
                $items->isEmpty()
                || $items->count() !== $reservations->count()
            ) {
                return $this->flagPaymentForReview(
                    $lockedPayment,
                    'Inventory reservation coverage mismatch.'
                );
            }

            $reservationsByItem =
                $reservations->keyBy('order_item_id');

            foreach ($items as $item) {

                $reservation = $reservationsByItem
                    ->get($item->id);

                if (
                    !$reservation
                    || !$reservation->isActive()
                    || !$reservation->expires_at
                    || $paidAt->greaterThanOrEqualTo(
                        $reservation->expires_at
                    )
                    || (int) $reservation->quantity !== (int) $item->quantity
                    || (int) $reservation->product_variant_id !== (int) $item->product_variant_id
                ) {
                    return $this->flagPaymentForReview(
                        $lockedPayment,
                        'Inventory reservation coverage mismatch.'
                    );
                }
            }

            /*
            |--------------------------------------------------------------------------
            | Preserve Previous States
            |--------------------------------------------------------------------------
            */

            $previousOrderStatus =
                $order->status;

            $previousOrderPaymentStatus =
                $order->payment_status;

            /*
            |--------------------------------------------------------------------------
            | Mark Payment Successful
            |--------------------------------------------------------------------------
            */

            $lockedPayment->status =
                PaymentTransactionStatus::Successful;

            $lockedPayment->requires_review = false;

            $lockedPayment->review_reason = null;

            $lockedPayment->failure_reason = null;

            $lockedPayment->next_verification_at = null;

            $lockedPayment->saveOrFail();

            /*
            |--------------------------------------------------------------------------
            | Confirm Order
            |--------------------------------------------------------------------------
            */

            $order->paid_minor = $receivedAmount;

            $order->payment_status = PaymentStatus::Paid;

            $order->status = OrderStatus::Confirmed;

            $order->paid_at = $paidAt;

            $order->confirmed_at = now();

            $order->saveOrFail();

            /*
            |--------------------------------------------------------------------------
            | Consume Reserved Inventory
            |--------------------------------------------------------------------------
            */

            $this->inventoryService->consumeOrder($order);

            /*
            |--------------------------------------------------------------------------
            | Mark Payment Applied
            |--------------------------------------------------------------------------
            */

            $lockedPayment->applied_at = now();

            $lockedPayment->saveOrFail();

            /*
            |--------------------------------------------------------------------------
            | Record Financial Audit History
            |--------------------------------------------------------------------------
            */

            $this->recordEvent(
                payment: $lockedPayment,
                eventType: 'payment_verified_and_applied',
                operationIdentifier: $providerTransactionId,
                title: 'Payment successfully verified',
                previousStatus: $previousPaymentStatus,
                newStatus: PaymentTransactionStatus::Successful,
                customerMessage: 'Your payment has been received and confirmed successfully.',
                customerVisible: true
            );

            /*
            |--------------------------------------------------------------------------
            | Record Order Status History
            |--------------------------------------------------------------------------
            */

            $this->orderStatusService
                ->recordPaymentConfirmed(
                    order: $order,
                    payment: $lockedPayment,
                    previousOrderStatus: $previousOrderStatus,
                    previousPaymentStatus: $previousOrderPaymentStatus
                );

            return $lockedPayment->refresh();

        }, 3);
    }

    /*
    |--------------------------------------------------------------------------
    | Recover Original Payment Review Reason
    |--------------------------------------------------------------------------
    */

    private function recoverOriginalReviewReason(
        Payment $payment
    ): ?string {

        $events = PaymentEvent::query()
            ->where('payment_id', $payment->id)
            ->where('event_type', 'payment_review_required')
            ->orderBy('id')
            ->get();

        if ($events->isEmpty()) {
            return null;
        }

        $reasons = [

            'Gateway transaction identity mismatch.',

            'Invalid provider transaction identifier.',

            'Provider transaction identifier changed.',

            'Duplicate provider transaction detected.',

            'Payment currency mismatch.',

            'Invalid received payment amount.',

            'Verified payment timestamp is missing.',

            'Invalid verified payment timestamp.',

            'Payment underpayment detected.',

            'Payment overpayment detected.',

            'Payment amount does not match order total.',

            'Unexpected payment channel.',

            'Another payment has already been applied to this order.',

            'Order is no longer eligible for automatic payment application.',

            'Payment timing requires manual reconciliation.',

            'Previously flagged payment requires reconciliation.',

            'Inventory reservation coverage mismatch.',

            'Previously verified payment amount changed.',

            'Payment state requires manual reconciliation.',

        ];

        $original = null;

        foreach ($events as $event) {

            $matched = null;

            foreach ($reasons as $reason) {

                $operationIdentifier = hash(
                    'sha256',
                    $payment->reference . '|' . $reason
                );

                $key = $this->referenceService
                    ->generatePaymentEventKey(
                        $payment->id,
                        'payment_review_required',
                        $operationIdentifier
                    );

                if (
                    hash_equals(
                        $event->idempotency_key,
                        $key
                    )
                ) {

                    $matched = $reason;

                    break;
                }
            }

            if ($matched === null) {
                return null;
            }

            $original ??= $matched;
        }

        return $original;
    }

    /*
    |--------------------------------------------------------------------------
    | Determine Whether Timing Review Can Be Recovered
    |--------------------------------------------------------------------------
    */

    private function canRecoverInitializationReview(
    Payment $payment
): bool {

    if (
        $payment->status
        !== PaymentTransactionStatus::InitializationUnknown

        || $payment->review_reason
        !== 'Payment initialization outcome requires reconciliation.'

        || !$payment->initialization_started_at

        || $payment->isApplied()

        || (int) $payment->refunded_minor !== 0
    ) {
        return false;
    }

    $initializationEventKey =
        $this->referenceService
            ->generatePaymentEventKey(
                $payment->id,
                'payment_initialization_uncertain',
                $payment->reference
            );

    $hasInitializationEvent = PaymentEvent::query()
        ->where('payment_id', $payment->id)
        ->where(
            'event_type',
            'payment_initialization_uncertain'
        )
        ->where(
            'idempotency_key',
            $initializationEventKey
        )
        ->exists();

    if (!$hasInitializationEvent) {
        return false;
    }

    $hasFinancialDiscrepancies = PaymentEvent::query()
        ->where('payment_id', $payment->id)
        ->where(
            'event_type',
            'payment_review_required'
        )
        ->exists();

    return !$hasFinancialDiscrepancies;
}

    private function canRecoverTimingReview(
        Payment $payment
    ): bool {

        if (
            $payment->status
            !== PaymentTransactionStatus::ReviewRequired
        ) {
            return false;
        }

        $originalReason =
            $this->recoverOriginalReviewReason($payment);

        if (
            $originalReason
            !== 'Payment timing requires manual reconciliation.'
        ) {
            return false;
        }

        $allowedReasons = [

            'Payment timing requires manual reconciliation.',

            'Previously flagged payment requires reconciliation.',

        ];

        if (
            !in_array(
                $payment->review_reason,
                $allowedReasons,
                true
            )
        ) {
            return false;
        }

        $allowedKeys = [];

        foreach ($allowedReasons as $reason) {

            $allowedKeys[] = $this->referenceService
                ->generatePaymentEventKey(
                    $payment->id,
                    'payment_review_required',
                    hash(
                        'sha256',
                        $payment->reference . '|' . $reason
                    )
                );
        }

        /*
         * Automatic recovery is forbidden if any other
         * financial discrepancy appears in the audit history.
         */

        $hasOtherReviewReasons = PaymentEvent::query()
            ->where('payment_id', $payment->id)
            ->where('event_type', 'payment_review_required')
            ->whereNotIn('idempotency_key', $allowedKeys)
            ->exists();

        return !$hasOtherReviewReasons;
    }

    /*
    |--------------------------------------------------------------------------
    | Flag Payment For Review
    |--------------------------------------------------------------------------
    */

    private function flagPaymentForReview(
        Payment $payment,
        string $reason
    ): Payment {

        if (DB::transactionLevel() === 0) {
            throw new LogicException(
                'Payment review requires a database transaction.'
            );
        }

        $previousStatus = $payment->status;

        $originalReason =
            $this->recoverOriginalReviewReason($payment);

        $payment->status =
            PaymentTransactionStatus::ReviewRequired;

        $payment->requires_review = true;

        $payment->review_reason =
            $originalReason
            ?? $payment->review_reason
            ?? $reason;

        /*
         * Only timing-related reviews are automatically
         * eligible for another verification attempt.
         */

        if (
            $reason === 'Payment timing requires manual reconciliation.'
            && (int) $payment->verification_attempts < max(
                1,
                min(
                    100,
                    (int) config(
                        'payments.reconciliation.maximum_automatic_attempts',
                        20
                    )
                )
            )
        ) {

            $payment->next_verification_at =
                now()->addMinutes(2);

        } else {

            $payment->next_verification_at = null;
        }

        $payment->saveOrFail();

        $this->recordEvent(
            payment: $payment,
            eventType: 'payment_review_required',
            operationIdentifier: hash(
                'sha256',
                $payment->reference . '|' . $reason
            ),
            title: 'Payment requires review',
            previousStatus: $previousStatus,
            newStatus: PaymentTransactionStatus::ReviewRequired,
            customerMessage: 'Your payment requires additional confirmation. Please do not make another payment.',
            customerVisible: true,
            description: $reason
        );

        return $payment->refresh();
    }

    /*
    |--------------------------------------------------------------------------
    | Retrieve Customer Payment
    |--------------------------------------------------------------------------
    */

    public function getCustomerPayment(
        User $user,
        string $publicId
    ): Payment {

        if (
            !$user->is_active
            || !$user->isCustomer()
            || !$user->hasVerifiedEmail()
        ) {
            throw new AuthorizationException(
                'You cannot access this payment.'
            );
        }

        return Payment::query()
            ->where('user_id', $user->id)
            ->where('public_id', $publicId)
            ->firstOrFail();
    }

    /*
    |--------------------------------------------------------------------------
    | Record Payment Audit Event
    |--------------------------------------------------------------------------
    */

    private function recordEvent(
        Payment $payment,
        string $eventType,
        string $operationIdentifier,
        string $title,
        ?PaymentTransactionStatus $previousStatus = null,
        ?PaymentTransactionStatus $newStatus = null,
        ?string $customerMessage = null,
        bool $customerVisible = false,
        ?string $description = null
    ): PaymentEvent {

        if (DB::transactionLevel() === 0) {
            throw new LogicException(
                'Payment events require a database transaction.'
            );
        }

        $key = $this->referenceService
            ->generatePaymentEventKey(
                $payment->id,
                $eventType,
                $operationIdentifier
            );

        $existing = PaymentEvent::query()
            ->where('idempotency_key', $key)
            ->first();

        if ($existing) {
            return $existing;
        }

        $event = new PaymentEvent();

        $event->forceFill([

            'public_id' =>
                $this->referenceService->generatePublicId(),

            'idempotency_key' => $key,

            'payment_id' => $payment->id,

            'event_type' => $eventType,

            'source' => 'system',

            'previous_status' => $previousStatus?->value,

            'new_status' => $newStatus?->value,

            'provider_status' => $payment->provider_status,

            'currency' => $payment->currency,

            'expected_amount_minor' => $payment->amount_minor,

            'received_amount_minor' => $payment->paid_minor,

            'actor_type' => 'system',

            'title' => $title,

            'description' => $description,

            'customer_message' => $customerMessage,

            'is_customer_visible' => $customerVisible,

            'occurred_at' => now(),

            'created_at' => now(),

        ]);

        $event->saveOrFail();

        return $event;
    }

    /*
    |--------------------------------------------------------------------------
    | Lock Customer Account
    |--------------------------------------------------------------------------
    */

    private function lockCustomer(
        User $user
    ): User {

        $customer = User::query()
            ->whereKey($user->id)
            ->lockForUpdate()
            ->firstOrFail();

        if (
            !$customer->is_active
            || !$customer->isCustomer()
            || !$customer->hasVerifiedEmail()
            || (int) $customer->security_version !== (int) $user->security_version
        ) {
            throw new AuthorizationException(
                'Your account is not eligible to make payments.'
            );
        }

        return $customer;
    }

    /*
    |--------------------------------------------------------------------------
    | Validate Payment Channel
    |--------------------------------------------------------------------------
    */

    private function assertChannelAvailable(
        string $channel
    ): void {

        $available = match ($channel) {

            'card' =>
                $this->paystackService->isCardEnabled(),

            'bank_transfer' =>
                $this->paystackService->isBankTransferEnabled(),

            default => false,

        };

        if (!$available) {

            $this->fail(
                'The selected payment method is unavailable.'
            );
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Validation Failure
    |--------------------------------------------------------------------------
    */

    private function fail(
        string $message
    ): never {

        throw ValidationException::withMessages([

            'payment' => $message,

        ]);
    }
}