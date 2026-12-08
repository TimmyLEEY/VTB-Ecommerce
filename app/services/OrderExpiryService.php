<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\FulfillmentStatus;
use App\Models\Order;
use App\Models\Payment;
use Illuminate\Support\Facades\DB;

class OrderExpiryService
{
    public function __construct(
        private readonly InventoryService $inventoryService
    ) {}

    public function expireUnpaidOrder(Order $order): bool
    {
        return DB::transaction(function () use ($order) {

            $lockedOrder = Order::query()
                ->whereKey($order->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lockedOrder->status === OrderStatus::Expired) {
                return true;
            }

            if (
                $lockedOrder->status !== OrderStatus::AwaitingPayment

                || $lockedOrder->fulfillment_status
                    !== FulfillmentStatus::Unfulfilled

                || !$lockedOrder->expires_at

                || $lockedOrder->expires_at->isFuture()

                || (int) $lockedOrder->paid_minor !== 0

                || (int) $lockedOrder->refunded_minor !== 0

                || !in_array(
                    $lockedOrder->payment_status,
                    [
                        PaymentStatus::Unpaid,
                        PaymentStatus::Failed,
                    ],
                    true
                )
            ) {
                return false;
            }

            $payments = Payment::query()
                ->where('order_id', $lockedOrder->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            /*
             * Existing payment attempts must be reconciled.
             * Never assume that an expired local reservation
             * means Paystack did not receive payment.
             */

            if ($payments->isNotEmpty()) {
                return false;
            }

            $lockedOrder->status = OrderStatus::Expired;

            $lockedOrder->saveOrFail();

            $this->inventoryService->releaseOrder(
                $lockedOrder,
                'Order reservation expired without a payment attempt.',
                true
            );

            return true;

        }, 3);
    }

    public function expireCustomerOrders(int $userId): int
    {
        $expiredCount = 0;

        Order::query()
            ->where('user_id', $userId)
            ->where(
                'status',
                OrderStatus::AwaitingPayment->value
            )
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->chunkById(50, function ($orders) use (
                &$expiredCount
            ) {

                foreach ($orders as $order) {

                    if ($this->expireUnpaidOrder($order)) {
                        $expiredCount++;
                    }

                }

            });

        return $expiredCount;
    }

    public function expireOutstandingOrders(): int
    {
        $expiredCount = 0;

        Order::query()
            ->where(
                'status',
                OrderStatus::AwaitingPayment->value
            )
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->chunkById(50, function ($orders) use (
                &$expiredCount
            ) {

                foreach ($orders as $order) {

                    if ($this->expireUnpaidOrder($order)) {
                        $expiredCount++;
                    }

                }

            });

        return $expiredCount;
    }
}