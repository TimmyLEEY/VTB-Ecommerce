<?php

namespace App\Console\Commands;

use App\Models\Order;
use App\Models\Payment;
use App\Services\PaymentService;
use App\Services\PaystackService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

class ReconcilePaystackPayments extends Command
{
    protected $signature =
        'payments:reconcile {--limit=10}';

    protected $description =
        'Independently reconcile outstanding Paystack payments';

    private const RECOVERABLE_REVIEW_REASONS = [
        'Payment timing requires manual reconciliation.',
        'Previously flagged payment requires reconciliation.',
        'Payment initialization outcome requires reconciliation.',
    ];

    public function handle(
        PaymentService $paymentService,
        PaystackService $paystackService
    ): int {

        if (!config('payments.reconciliation.enabled', true)) {

            $this->info(
                'Automatic payment reconciliation is disabled.'
            );

            return self::SUCCESS;
        }

        $batchSize = max(
            1,
            min(
                100,
                (int) config(
                    'payments.reconciliation.batch_size',
                    100
                )
            )
        );

        $limit = max(
            1,
            min(
                $batchSize,
                (int) $this->option('limit')
            )
        );

        $environment = $paystackService->getEnvironment();

        $merchant = $paystackService->getMerchantAccount();

        $payments = Payment::query()
            ->where('provider', 'paystack')
            ->where('environment', $environment)
            ->where('merchant_account', $merchant)
            ->whereNull('applied_at')
            ->whereNotNull('next_verification_at')
            ->where('next_verification_at', '<=', now())
            ->orderBy('next_verification_at')
            ->orderBy('id')
            ->limit($limit)
            ->get();

        if ($payments->isEmpty()) {

            $this->info(
                'No payments require reconciliation.'
            );

            return self::SUCCESS;
        }

        $processed = 0;
        $confirmed = 0;
        $skipped = 0;
        $errors = 0;

        foreach ($payments as $payment) {

            try {

                if (!$this->claimPayment($payment)) {

                    $skipped++;

                    continue;
                }

            } catch (Throwable $exception) {

                report($exception);

                $errors++;

                continue;
            }

            $processed++;

            try {

                $result = $paymentService
                    ->verifyPayment($payment);

            } catch (Throwable $exception) {

                report($exception);

                $errors++;

                $this->handleFailedVerification(
                    $payment
                );

                continue;
            }

            if ($result->isApplied()) {

                $confirmed++;

                continue;
            }

            try {

                $this->scheduleNextAttempt(
                    $result,
                    false
                );

            } catch (Throwable $exception) {

                report($exception);

                $errors++;
            }
        }

        $this->table(
            [
                'Processed',
                'Confirmed',
                'Skipped',
                'Errors',
            ],
            [[
                $processed,
                $confirmed,
                $skipped,
                $errors,
            ]]
        );

        return $errors > 0
            ? self::FAILURE
            : self::SUCCESS;
    }

    /*
    |--------------------------------------------------------------------------
    | Maximum Automatic Verification Attempts
    |--------------------------------------------------------------------------
    */

    private function maximumAttempts(): int
    {
        return max(
            1,
            min(
                100,
                (int) config(
                    'payments.reconciliation.maximum_automatic_attempts',
                    20
                )
            )
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Configured Retry Intervals
    |--------------------------------------------------------------------------
    */

    private function retryDelays(): array
    {
        $defaults = [
            30,
            60,
            120,
            300,
            900,
            1800,
            3600,
            10800,
        ];

        $configured = config(
            'payments.reconciliation.retry_delays_seconds',
            $defaults
        );

        if (!is_array($configured)) {

            return $defaults;
        }

        $delays = [];

        foreach ($configured as $delay) {

            if (
                is_int($delay)
                && $delay >= 10
                && $delay <= 86400
            ) {

                $delays[] = $delay;
            }
        }

        return empty($delays)
            ? $defaults
            : $delays;
    }

    /*
    |--------------------------------------------------------------------------
    | Determine Whether Automatic Verification Must Stop
    |--------------------------------------------------------------------------
    */

    private function requiresManualReview(
        Payment $payment
    ): bool {

        if (!$payment->isUnderReview()) {

            return false;
        }

        return !in_array(
            $payment->review_reason,
            self::RECOVERABLE_REVIEW_REASONS,
            true
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Claim Payment Verification
    |--------------------------------------------------------------------------
    */

    private function claimPayment(
        Payment $payment
    ): bool {

        return DB::transaction(function () use (
            $payment
        ) {

            Order::query()
                ->whereKey($payment->order_id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedPayment = Payment::query()
                ->whereKey($payment->id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->assertPaymentIdentity(
                $payment,
                $lockedPayment
            );

            if (
                $lockedPayment->isApplied()

                || !$lockedPayment->next_verification_at

                || $lockedPayment
                    ->next_verification_at
                    ->isFuture()
            ) {

                return false;
            }

            if (
                $this->requiresManualReview(
                    $lockedPayment
                )

                || (int) $lockedPayment
                    ->verification_attempts
                    >= $this->maximumAttempts()
            ) {

                $this->markForManualReview(
                    $lockedPayment,
                    (int) $lockedPayment
                        ->verification_attempts,
                    false
                );

                return false;
            }

            /*
             * Temporary scheduler claim.
             *
             * A crashed scheduler can recover after
             * the five-minute claim expires.
             */

            $lockedPayment->forceFill([
                'next_verification_at' =>
                    now()->addMinutes(5),
            ])->saveOrFail();

            return true;

        }, 3);
    }

    /*
    |--------------------------------------------------------------------------
    | Verify Payment Record Identity
    |--------------------------------------------------------------------------
    */

    private function assertPaymentIdentity(
        Payment $original,
        Payment $locked
    ): void {

        if (
            (int) $original->id
                !== (int) $locked->id

            || (int) $original->order_id
                !== (int) $locked->order_id

            || (int) $original->user_id
                !== (int) $locked->user_id

            || $original->reference
                !== $locked->reference

            || $original->provider
                !== $locked->provider

            || $original->environment
                !== $locked->environment

            || $original->merchant_account
                !== $locked->merchant_account
        ) {

            throw new \LogicException(
                'Payment reconciliation identity mismatch.'
            );
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Handle Failed Verification
    |--------------------------------------------------------------------------
    */

    private function handleFailedVerification(
        Payment $payment
    ): void {

        try {

            $this->scheduleNextAttempt(
                $payment,
                true
            );

        } catch (Throwable $exception) {

            report($exception);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Mark Payment For Manual Review
    |--------------------------------------------------------------------------
    */

    private function markForManualReview(
        Payment $payment,
        int $attempts,
        bool $apiFailure
    ): void {

        $payment->forceFill([

            'verification_attempts' =>
                $attempts,

            'requires_review' => true,

            'review_reason' =>
                $payment->review_reason

                ?? 'Automatic payment verification requires manual reconciliation.',

            'next_verification_at' => null,

            'last_verification_error' =>
                $apiFailure

                    ? 'Payment verification could not be completed.'

                    : $payment->last_verification_error,

        ])->saveOrFail();
    }

    /*
    |--------------------------------------------------------------------------
    | Schedule Next Verification
    |--------------------------------------------------------------------------
    */

    private function scheduleNextAttempt(
        Payment $payment,
        bool $apiFailure
    ): void {

        DB::transaction(function () use (
            $payment,
            $apiFailure
        ) {

            Order::query()
                ->whereKey($payment->order_id)
                ->lockForUpdate()
                ->firstOrFail();

            $lockedPayment = Payment::query()
                ->whereKey($payment->id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->assertPaymentIdentity(
                $payment,
                $lockedPayment
            );

            if ($lockedPayment->isApplied()) {

                return;
            }

            $attempts = (int)
                $lockedPayment->verification_attempts;

            if ($apiFailure) {

                $attempts++;
            }

            /*
             * Manual review and attempt limits take
             * priority over new webhook requests.
             */

            if (
                $this->requiresManualReview(
                    $lockedPayment
                )

                || $attempts >= $this->maximumAttempts()
            ) {

                $this->markForManualReview(
                    $lockedPayment,
                    $attempts,
                    $apiFailure
                );

                return;
            }

            /*
             * Preserve verification requests scheduled
             * by a more recent webhook.
             */

            if (
                $lockedPayment->next_verification_at

                && $lockedPayment
                    ->next_verification_at
                    ->lte(now())
            ) {

                if ($apiFailure) {

                    $lockedPayment->forceFill([

                        'verification_attempts' =>
                            $attempts,

                        'last_verification_error' =>
                            'Payment verification is temporarily unavailable.',

                    ])->saveOrFail();
                }

                return;
            }

            $delays = $this->retryDelays();

            $index = min(
                max(0, $attempts - 1),
                count($delays) - 1
            );

            $lockedPayment->forceFill([

                'verification_attempts' =>
                    $attempts,

                'next_verification_at' =>
                    now()->addSeconds(
                        $delays[$index]
                    ),

                'last_verification_error' =>
                    $apiFailure

                        ? 'Payment verification is temporarily unavailable.'

                        : null,

            ])->saveOrFail();

        }, 3);
    }
}