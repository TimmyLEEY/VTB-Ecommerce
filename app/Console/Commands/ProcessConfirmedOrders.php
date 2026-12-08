<?php

namespace App\Console\Commands;

use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Services\OrderCartCleanupService;
use App\Services\OrderConfirmationEmailService;
use Illuminate\Console\Command;
use Throwable;

class ProcessConfirmedOrders extends Command
{
    protected $signature =
        'orders:process-confirmed {--limit=20}';

    protected $description =
        'Process confirmed order cart cleanup and confirmation emails';

    public function handle(

        OrderCartCleanupService $cartCleanup,

        OrderConfirmationEmailService $confirmationEmail

    ): int {

        $limit = max(

            1,

            min(
                100,
                (int) $this->option('limit')
            )

        );

        $cleaned = 0;

        $emailsSent = 0;

        $errors = 0;

        /*
        |--------------------------------------------------------------------------
        | Process Shopping Bag Cleanup
        |--------------------------------------------------------------------------
        */

        $cartOrders = Order::query()

            ->where(
                'payment_status',
                PaymentStatus::Paid->value
            )

            ->whereNotNull('confirmed_at')

            ->whereNotNull('cart_snapshot')

            ->whereNull('cart_cleaned_at')

            ->orderBy('id')

            ->limit($limit)

            ->get();

        foreach ($cartOrders as $order) {

            try {

                if ($cartCleanup->clean($order)) {

                    $cleaned++;
                }

            } catch (Throwable $exception) {

                report($exception);

                $errors++;
            }
        }

        /*
        |--------------------------------------------------------------------------
        | Process Confirmation Emails
        |--------------------------------------------------------------------------
        */

        $emailOrders = Order::query()

            ->where(
                'payment_status',
                PaymentStatus::Paid->value
            )

            ->whereNotNull('confirmed_at')

            ->whereNull('confirmation_email_sent_at')

            ->where(
                'confirmation_email_attempts',
                '<',
                5
            )

            ->where(function ($query) {

                $query->whereNull(
                    'confirmation_email_next_attempt_at'
                )

                ->orWhere(

                    'confirmation_email_next_attempt_at',

                    '<=',

                    now()

                );
            })

            ->where(function ($query) {

                $query->whereNull(
                    'confirmation_email_claimed_at'
                )

                ->orWhere(

                    'confirmation_email_claimed_at',

                    '<=',

                    now()->subMinutes(15)

                );
            })

            ->orderBy('id')

            ->limit($limit)

            ->get();

        foreach ($emailOrders as $order) {

            try {

                if ($confirmationEmail->send($order)) {

                    $emailsSent++;
                }

            } catch (Throwable $exception) {

                report($exception);

                $errors++;
            }
        }

        $this->table(

            [

                'Shopping bags cleaned',

                'Confirmation emails sent',

                'Processing errors',

            ],

            [[

                $cleaned,

                $emailsSent,

                $errors,

            ]]

        );

        return $errors > 0
            ? self::FAILURE
            : self::SUCCESS;
    }
}