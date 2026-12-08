<?php

namespace App\Services;

use App\Mail\OrderConfirmationMail;
use App\Models\Order;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

class OrderConfirmationEmailService
{
    public function send(Order $order): bool
    {
        $claimedAt = DB::transaction(
            function () use ($order) {

                $lockedOrder = Order::query()
                    ->whereKey($order->id)
                    ->lockForUpdate()
                    ->firstOrFail();

                if (
                    !$lockedOrder->isPaid()
                    || !$lockedOrder->confirmed_at
                    || $lockedOrder->confirmation_email_sent_at
                ) {
                    return null;
                }

                if (
                    (int) $lockedOrder
                        ->confirmation_email_attempts >= 5
                ) {
                    return null;
                }

                if (
                    $lockedOrder
                        ->confirmation_email_next_attempt_at

                    && now()->lt(
                        $lockedOrder
                            ->confirmation_email_next_attempt_at
                    )
                ) {
                    return null;
                }

                if (
                    $lockedOrder
                        ->confirmation_email_claimed_at

                    && now()->subMinutes(15)->lt(
                        $lockedOrder
                            ->confirmation_email_claimed_at
                    )
                ) {
                    return null;
                }

                $payment = $lockedOrder
                    ->payments()
                    ->whereNotNull('applied_at')
                    ->lockForUpdate()
                    ->first();

                if (
                    !$payment
                    || !$payment->isSuccessful()
                    || !$payment->isVerified()
                    || !$payment->isApplied()
                    || $payment->isUnderReview()
                    || $payment->currency !== $lockedOrder->currency
                    || (int) $payment->paid_minor
                        !== (int) $lockedOrder->total_minor
                ) {
                    return null;
                }

                $claimedAt = now()->format(
                    'Y-m-d H:i:s'
                );

                $lockedOrder->forceFill([

                    'confirmation_email_claimed_at' =>
                        $claimedAt,

                    'confirmation_email_attempts' =>
                        (int) $lockedOrder
                            ->confirmation_email_attempts + 1,

                    'confirmation_email_error' =>
                        null,

                ])->saveOrFail();

                return $claimedAt;

            },
            3
        );

        if (!$claimedAt) {
            return false;
        }

        try {

            $freshOrder = Order::query()
                ->with('items')
                ->findOrFail($order->id);

            if (
                !$freshOrder->isPaid()
                || !$freshOrder->confirmed_at
            ) {

                $this->releaseClaim(
                    $order->id,
                    $claimedAt
                );

                return false;
            }

            if (
                !filter_var(
                    $freshOrder->customer_email,
                    FILTER_VALIDATE_EMAIL
                )
            ) {

                throw new \RuntimeException(
                    'Invalid customer email address.'
                );
            }

            Mail::to(
                $freshOrder->customer_email
            )->send(

                new OrderConfirmationMail(
                    $freshOrder
                )

            );

            $updated = Order::query()

                ->whereKey($order->id)

                ->where(
                    'confirmation_email_claimed_at',
                    $claimedAt
                )

                ->whereNull(
                    'confirmation_email_sent_at'
                )

                ->update([

                    'confirmation_email_sent_at' =>
                        now(),

                    'confirmation_email_claimed_at' =>
                        null,

                    'confirmation_email_next_attempt_at' =>
                        null,

                    'confirmation_email_error' =>
                        null,

                ]);

            return $updated === 1;

        } catch (Throwable $exception) {

            report($exception);

            Order::query()

                ->whereKey($order->id)

                ->where(
                    'confirmation_email_claimed_at',
                    $claimedAt
                )

                ->whereNull(
                    'confirmation_email_sent_at'
                )

                ->update([

                    'confirmation_email_claimed_at' =>
                        null,

                    'confirmation_email_next_attempt_at' =>
                        now()->addMinutes(15),

                    'confirmation_email_error' =>
                        'Order confirmation email could not be sent.',

                ]);

            return false;
        }
    }

    private function releaseClaim(
        int $orderId,
        string $claimedAt
    ): void {

        Order::query()

            ->whereKey($orderId)

            ->where(
                'confirmation_email_claimed_at',
                $claimedAt
            )

            ->update([

                'confirmation_email_claimed_at' =>
                    null,

            ]);
    }
}