<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\FulfillmentStatus;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\Auth\Access\AuthorizationException;
use LogicException;

class OrderStatusService
{
    /*
    |--------------------------------------------------------------------------
    | Allowed fulfillment transitions
    |--------------------------------------------------------------------------
    */

    private const FULFILLMENT_TRANSITIONS = [

        'unfulfilled' => [
            'preparing',
        ],

        'preparing' => [
            'packed',
        ],

        'packed' => [
            'awaiting_dispatch',
        ],

        'awaiting_dispatch' => [
            'shipped',
        ],

        'shipped' => [
            'out_for_delivery',
            'delivered',
            'delivery_failed',
        ],

        'out_for_delivery' => [
            'delivered',
            'delivery_failed',
        ],

        'delivery_failed' => [
            'awaiting_dispatch',
            'out_for_delivery',
        ],

        'delivered' => [],

        'returned' => [],

        'cancelled' => [],

    ];

    /*
    |--------------------------------------------------------------------------
    | Update fulfillment
    |--------------------------------------------------------------------------
    */

    public function updateFulfillment(
        Order $order,
        FulfillmentStatus $newStatus,
        User $admin,
        ?string $reason = null
    ): Order {

        return DB::transaction(function () use (
            $order,
            $newStatus,
            $admin,
            $reason
        ) {

            $actor = User::query()
                ->whereKey($admin->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (
                $actor->role !== 'admin' ||
                !$actor->isActive() ||
                !$actor->hasVerifiedEmail()
            ) {

                throw new AuthorizationException(
                    'You are not authorized to manage orders.'
                );

            }

            $lockedOrder = Order::query()
                ->whereKey($order->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (
                !in_array(
                    $lockedOrder->status,
                    [
                        OrderStatus::Confirmed,
                        OrderStatus::Processing,
                    ],
                    true
                )
            ) {

                throw ValidationException::withMessages([

                    'status' =>
                        'This order is not available for fulfillment.',

                ]);

            }

            if (!$lockedOrder->isPaid()) {

                throw ValidationException::withMessages([

                    'payment' =>
                        'Only fully paid orders can be fulfilled.',

                ]);

            }

            $previousStatus = $lockedOrder
                ->fulfillment_status;

            if ($previousStatus === $newStatus) {

                return $lockedOrder;

            }

            $allowed = self::FULFILLMENT_TRANSITIONS[
                $previousStatus->value
            ] ?? [];

            if (
                !in_array(
                    $newStatus->value,
                    $allowed,
                    true
                )
            ) {

                throw ValidationException::withMessages([

                    'fulfillment_status' =>
                        'The requested fulfillment transition is not allowed.',

                ]);

            }

            if (
                $newStatus === FulfillmentStatus::DeliveryFailed

                && trim($reason ?? '') === ''
            ) {

                throw ValidationException::withMessages([

                    'reason' =>
                        'Please provide a reason for the unsuccessful delivery.',

                ]);

            }

            $previousOrderStatus = $lockedOrder->status;

            $lockedOrder->fulfillment_status = $newStatus;

            switch ($newStatus) {

                case FulfillmentStatus::Preparing:

                    $lockedOrder->status =
                        OrderStatus::Processing;

                    $lockedOrder->processing_at ??= now();

                    break;

                case FulfillmentStatus::Packed:

                    $lockedOrder->packed_at ??= now();

                    break;

                case FulfillmentStatus::Shipped:

                    $lockedOrder->shipped_at ??= now();

                    break;

                case FulfillmentStatus::Delivered:

                    $lockedOrder->delivered_at ??= now();

                    $lockedOrder->status =
                        OrderStatus::Completed;

                    break;

                default:

                    break;

            }

            $lockedOrder->saveOrFail();

            $this->recordHistory(

                order: $lockedOrder,

                statusType: 'fulfillment',

                previousStatus: $previousStatus->value,

                newStatus: $newStatus->value,

                actor: $actor,

                actorType: 'admin',

                reason: $reason,

                customerMessage: $this->customerMessage(
                    $newStatus
                ),

                customerVisible: true

            );

            if (
                $previousOrderStatus !==
                $lockedOrder->status
            ) {

                $this->recordHistory(

                    order: $lockedOrder,

                    statusType: 'order',

                    previousStatus:
                        $previousOrderStatus->value,

                    newStatus:
                        $lockedOrder->status->value,

                    actor: $actor,

                    actorType: 'admin',

                    customerVisible: false

                );

            }

            return $lockedOrder->refresh();

        }, 3);
    }

    /*
    |--------------------------------------------------------------------------
    | Initial order history
    |--------------------------------------------------------------------------
    */

    public function recordOrderCreated(
        Order $order
    ): void {

        if (DB::transactionLevel() === 0) {

            throw new LogicException(
                'Order creation history requires a database transaction.'
            );

        }

        if (
            !$order->exists ||
            $order->status !== OrderStatus::AwaitingPayment ||
            $order->payment_status !== PaymentStatus::Unpaid
        ) {

            throw new LogicException(
                'Invalid initial order state.'
            );

        }

        $this->recordHistory(

            order: $order,

            statusType: 'order',

            previousStatus: null,

            newStatus: OrderStatus::AwaitingPayment->value,

            actorType: 'system',

            customerMessage:
                'Your order has been created and is awaiting payment.',

            customerVisible: true

        );
    }

    /*
    |--------------------------------------------------------------------------
    | Append-only history
    |--------------------------------------------------------------------------
    */

    private function recordHistory(
        Order $order,
        string $statusType,
        ?string $previousStatus,
        string $newStatus,
        ?User $actor = null,
        string $actorType = 'system',
        ?string $reason = null,
        ?string $customerMessage = null,
        bool $customerVisible = false,
        array $metadata = []
    ): OrderStatusHistory {

        if (DB::transactionLevel() === 0) {

            throw new LogicException(
                'Order history requires a database transaction.'
            );

        }

        $history = new OrderStatusHistory();

        $history->order_id = $order->id;

        $history->changed_by = $actor?->id;

        $history->actor_type = $actorType;

        $history->actor_name = $actor?->name;

        $history->status_type = $statusType;

        $history->previous_status = $previousStatus;

        $history->new_status = $newStatus;

        $history->reason = $reason;

        $history->customer_message = $customerMessage;

        $history->is_customer_visible = $customerVisible;

        $history->metadata = $metadata ?: null;

        $history->created_at = now();

        $history->saveOrFail();

        return $history;
    }

    /*
    |--------------------------------------------------------------------------
    | Customer-facing messages
    |--------------------------------------------------------------------------
    */

    private function customerMessage(
        FulfillmentStatus $status
    ): string {

        return match ($status) {

            FulfillmentStatus::Unfulfilled =>
                'Your order is awaiting preparation.',

            FulfillmentStatus::Preparing =>
                'Your VTB pieces are being carefully prepared.',

            FulfillmentStatus::Packed =>
                'Your order has been packed.',

            FulfillmentStatus::AwaitingDispatch =>
                'Your order is ready for dispatch.',

            FulfillmentStatus::Shipped =>
                'Your order has been dispatched.',

            FulfillmentStatus::OutForDelivery =>
                'Your order is out for delivery.',

            FulfillmentStatus::Delivered =>
                'Your order has been marked as delivered.',

            FulfillmentStatus::DeliveryFailed =>
                'Your delivery was unsuccessful. Our team will assist you.',

            FulfillmentStatus::Returned =>
                'Your order has been returned.',

            FulfillmentStatus::Cancelled =>
                'Fulfillment of your order has been cancelled.',

        };
    }
}