<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\FulfillmentStatus;
use App\Models\Order;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\Auth\Access\AuthorizationException;

class OrderCancellationService
{
    public function __construct(
        private readonly InventoryService $inventoryService,
        private readonly OrderStatusService $orderStatusService,
        private readonly AdminAuditService $adminAuditService
    ) {}

    /*
    |--------------------------------------------------------------------------
    | Determine Cancellation Eligibility
    |--------------------------------------------------------------------------
    |
    | Used for displaying the cancellation interface.
    | All conditions are checked again inside the transaction.
    |
    */

    public function canCancel(Order $order): bool
    {
        return $this->hasEligibleState($order)
            && !$order->payments()->exists();
    }

    /*
    |--------------------------------------------------------------------------
    | Cancel Unpaid Order
    |--------------------------------------------------------------------------
    */

    public function cancelUnpaidOrder(
        Order $order,
        User $admin,
        string $reason
    ): Order {

        $reason = trim($reason);

        if (
            $reason === ''
            || mb_strlen($reason) > 500
        ) {

            throw ValidationException::withMessages([
                'reason' =>
                    'Please provide a cancellation reason of no more than 500 characters.',
            ]);
        }

        return DB::transaction(function () use (
            $order,
            $admin,
            $reason
        ) {

            /*
            |--------------------------------------------------------------------------
            | Lock and Authorize Administrator
            |--------------------------------------------------------------------------
            */

            $actor = User::query()
                ->whereKey($admin->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (
                !$actor->hasAdminPermission('orders.manage')

                || (int) $actor->security_version
                    !== (int) $admin->security_version
            ) {

                throw new AuthorizationException(
                    'You are not authorized to cancel orders.'
                );
            }

            /*
            |--------------------------------------------------------------------------
            | Lock Order
            |--------------------------------------------------------------------------
            */

            $lockedOrder = Order::query()
                ->whereKey($order->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            /*
            |--------------------------------------------------------------------------
            | Lock Existing Payment Attempts
            |--------------------------------------------------------------------------
            */

            $payments = Payment::query()
                ->where('order_id', $lockedOrder->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            /*
            |--------------------------------------------------------------------------
            | Protect Against Duplicate Cancellation
            |--------------------------------------------------------------------------
            */

            if (
                $lockedOrder->status
                    === OrderStatus::Cancelled

                && $lockedOrder->fulfillment_status
                    === FulfillmentStatus::Cancelled

                && (int) $lockedOrder->paid_minor === 0

                && (int) $lockedOrder->refunded_minor === 0

                && $payments->isEmpty()

                && $lockedOrder->cancelled_at
            ) {

                return $lockedOrder;
            }

            /*
            |--------------------------------------------------------------------------
            | Validate Order State
            |--------------------------------------------------------------------------
            */

            if (!$this->hasEligibleState($lockedOrder)) {

                throw ValidationException::withMessages([
                    'cancellation' =>
                        'This order cannot be cancelled through the unpaid order cancellation process.',
                ]);
            }

            /*
            |--------------------------------------------------------------------------
            | Protect Against Unresolved Payments
            |--------------------------------------------------------------------------
            */

            if ($payments->isNotEmpty()) {

                throw ValidationException::withMessages([
                    'cancellation' =>
                        'This order has existing payment attempts. Payment reconciliation is required before cancellation.',
                ]);
            }

            /*
            |--------------------------------------------------------------------------
            | Update Order Status
            |--------------------------------------------------------------------------
            */

            $previousStatus =
                $lockedOrder->status;

            $lockedOrder->status =
                OrderStatus::Cancelled;

            $lockedOrder->fulfillment_status =
                FulfillmentStatus::Cancelled;

            $lockedOrder->cancelled_at =
                now();

            $lockedOrder->cancellation_reason =
                $reason;

            $lockedOrder->saveOrFail();

            /*
            |--------------------------------------------------------------------------
            | Release Reserved Inventory
            |--------------------------------------------------------------------------
            |
            | False means this is a cancellation,
            | not an automatic reservation expiry.
            |
            */

            $this->inventoryService->releaseOrder(
                $lockedOrder,
                'Order cancelled by administrator: ' . $reason,
                false
            );

            /*
            |--------------------------------------------------------------------------
            | Record Order History
            |--------------------------------------------------------------------------
            */

            $this->orderStatusService
                ->recordOrderCancelled(
                    order: $lockedOrder,
                    actor: $actor,
                    reason: $reason
                );

            /*
            |--------------------------------------------------------------------------
            | Record Administrator Audit
            |--------------------------------------------------------------------------
            */

            $this->adminAuditService->record(

                actor: $actor,

                action: 'order.cancelled',

                description:
                    'Cancelled unpaid order '
                    . $lockedOrder->order_number,

                metadata: [

                    'order_id' =>
                        $lockedOrder->id,

                    'order_public_id' =>
                        $lockedOrder->public_id,

                    'previous_status' =>
                        $previousStatus->value,

                    'new_status' =>
                        OrderStatus::Cancelled->value,

                    'reason' => $reason,

                    'inventory_released' => true,

                    'payment_received' => false,

                ]

            );

            return $lockedOrder->refresh();

        }, 3);
    }

    /*
    |--------------------------------------------------------------------------
    | Eligible Unpaid Order State
    |--------------------------------------------------------------------------
    */

    private function hasEligibleState(
        Order $order
    ): bool {

        return $order->exists

            && $order->status
                === OrderStatus::AwaitingPayment

            && $order->fulfillment_status
                === FulfillmentStatus::Unfulfilled

            && in_array(
                $order->payment_status,
                [
                    PaymentStatus::Unpaid,
                    PaymentStatus::Failed,
                ],
                true
            )

            && (int) $order->paid_minor === 0

            && (int) $order->refunded_minor === 0

            && !$order->paid_at

            && !$order->confirmed_at

            && !$order->cancelled_at;
    }
}