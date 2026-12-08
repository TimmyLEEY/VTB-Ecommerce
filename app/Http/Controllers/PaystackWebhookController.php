<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Payment;
use App\Services\PaystackService;
use App\Services\PaymentReferenceService;
use App\Services\PaystackWebhookSignatureService;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use JsonException;
use LogicException;

class PaystackWebhookController extends Controller
{
    private const RECOVERABLE_REVIEW_REASONS = [

        'Payment timing requires manual reconciliation.',

        'Previously flagged payment requires reconciliation.',

        'Payment initialization outcome requires reconciliation.',

    ];

    public function __construct(
        private readonly PaystackService $paystackService,
        private readonly PaymentReferenceService $referenceService,
        private readonly PaystackWebhookSignatureService $signatureService
    ) {}

    public function __invoke(
        Request $request
    ): JsonResponse {

        /*
        |--------------------------------------------------------------------------
        | Authenticate Webhook
        |--------------------------------------------------------------------------
        */

        if (!$this->signatureService->verify($request)) {

            return response()->json([

                'success' => false,

                'message' => 'Invalid webhook signature.',

            ], 401);
        }

        /*
        |--------------------------------------------------------------------------
        | Decode Raw Payload
        |--------------------------------------------------------------------------
        */

        try {

            $payload = json_decode(
                $request->getContent(),
                true,
                512,
                JSON_THROW_ON_ERROR
                    | JSON_BIGINT_AS_STRING
            );

        } catch (JsonException $exception) {

            return response()->json([

                'success' => false,

                'message' => 'Invalid webhook payload.',

            ], 400);
        }

        if (
            !is_array($payload)

            || !is_string($payload['event'] ?? null)
        ) {

            return response()->json([

                'success' => false,

            ], 400);
        }

        /*
        |--------------------------------------------------------------------------
        | Supported Webhook Events
        |--------------------------------------------------------------------------
        */

        if ($payload['event'] !== 'charge.success') {

            return $this->acknowledge();
        }

        $data = $payload['data'] ?? null;

        if (!is_array($data)) {

            return response()->json([

                'success' => false,

            ], 400);
        }

        /*
        |--------------------------------------------------------------------------
        | Validate Transaction Reference
        |--------------------------------------------------------------------------
        */

        $reference = $data['reference'] ?? null;

        if (
            !is_string($reference)

            || !$this->referenceService
                ->isValidReference($reference)
        ) {

            return response()->json([

                'success' => false,

            ], 400);
        }

        /*
        |--------------------------------------------------------------------------
        | Validate Gateway Environment
        |--------------------------------------------------------------------------
        */

        $environment = $this->paystackService
            ->getEnvironment();

        $merchant = $this->paystackService
            ->getMerchantAccount();

        if (
            isset($data['domain'])

            && $data['domain'] !== $environment
        ) {

            return $this->acknowledge();
        }

        /*
        |--------------------------------------------------------------------------
        | Locate Matching Payment
        |--------------------------------------------------------------------------
        */

        $payment = Payment::query()

            ->where('provider', 'paystack')

            ->where('environment', $environment)

            ->where('merchant_account', $merchant)

            ->where('reference', $reference)

            ->first();

        if (!$payment) {

            return $this->acknowledge();
        }

        /*
        |--------------------------------------------------------------------------
        | Schedule Independent Payment Verification
        |--------------------------------------------------------------------------
        */

        DB::transaction(function () use (
            $payment,
            $environment,
            $merchant,
            $reference
        ) {

            $order = Order::query()

                ->whereKey($payment->order_id)

                ->lockForUpdate()

                ->firstOrFail();

            $lockedPayment = Payment::query()

                ->whereKey($payment->id)

                ->lockForUpdate()

                ->firstOrFail();

            /*
             * Validate payment identity again after
             * acquiring database locks.
             */

            if (
                (int) $lockedPayment->order_id
                    !== (int) $order->id

                || (int) $lockedPayment->user_id
                    !== (int) $order->user_id

                || $lockedPayment->provider
                    !== 'paystack'

                || $lockedPayment->environment
                    !== $environment

                || $lockedPayment->merchant_account
                    !== $merchant

                || $lockedPayment->reference
                    !== $reference
            ) {

                throw new LogicException(
                    'Payment webhook identity mismatch.'
                );
            }

            /*
             * Never process an already applied payment.
             */

            if ($lockedPayment->isApplied()) {

                return;
            }

            /*
             * Respect the configured reconciliation policy.
             */

            if (
                !config(
                    'payments.reconciliation.enabled',
                    true
                )
            ) {

                return;
            }

            /*
             * Respect maximum automatic attempts.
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
                (int) $lockedPayment
                    ->verification_attempts
                    >= $maximumAttempts
            ) {

                $lockedPayment->forceFill([

                    'requires_review' => true,

                    'review_reason' =>
                        $lockedPayment->review_reason

                        ?? 'Automatic payment verification requires manual reconciliation.',

                    'next_verification_at' => null,

                ])->saveOrFail();

                return;
            }

            /*
             * Financial discrepancies must not
             * automatically restart verification.
             */

            if (
                $lockedPayment->isUnderReview()

                && !in_array(

                    $lockedPayment->review_reason,

                    self::RECOVERABLE_REVIEW_REASONS,

                    true

                )
            ) {

                if ($lockedPayment->next_verification_at) {

                    $lockedPayment->forceFill([

                        'next_verification_at' => null,

                    ])->saveOrFail();
                }

                return;
            }

            /*
             * Schedule immediate independent verification.
             *
             * Never trust the webhook amount or status
             * as sufficient proof of payment.
             */

            if (
                !$lockedPayment->next_verification_at

                || $lockedPayment
                    ->next_verification_at
                    ->isFuture()
            ) {

                $lockedPayment->forceFill([

                    'next_verification_at' => now(),

                ])->saveOrFail();
            }

        }, 3);

        return $this->acknowledge();
    }

    /*
    |--------------------------------------------------------------------------
    | Acknowledge Webhook
    |--------------------------------------------------------------------------
    */

    private function acknowledge(): JsonResponse
    {
        return response()->json([

            'success' => true,

        ], 200);
    }
}