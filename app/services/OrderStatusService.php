<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\FulfillmentStatus;
use App\Models\Order;
use App\Models\Payment;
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
    | Allowed Fulfillment Transitions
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
    | Update Order Fulfillment
    |--------------------------------------------------------------------------
    */


    public function availableFulfillmentTransitions(
        Order $order
    ): array {

        if (
            !$order->isPaid()
            || !in_array(
                $order->status,
                [
                    OrderStatus::Confirmed,
                    OrderStatus::Processing,
                ],
                true
            )
        ) {
            return [];
        }

        $allowed = self::FULFILLMENT_TRANSITIONS[$order->fulfillment_status->value] ?? [];

        return array_map(
            fn(string $status): FulfillmentStatus =>
            FulfillmentStatus::from($status),
            $allowed
        );
    }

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

            $canManageOrders = $actor->hasAdminPermission(
                'orders.manage'
            );

            $canManageShipping = $actor->hasAdminPermission(
                'shipping.manage'
            );

            if (
                (!$canManageOrders && !$canManageShipping)

                || (int) $actor->security_version
                !== (int) $admin->security_version
            ) {
                throw new AuthorizationException(
                    'You are not authorized to manage fulfillment.'
                );
            }
            $lockedOrder = Order::query()
                ->whereKey($order->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (!$lockedOrder->isPaid()) {

                throw ValidationException::withMessages([

                    'payment' =>
                    'Only fully paid orders can be fulfilled.',

                ]);
            }

            $previousStatus =
                $lockedOrder->fulfillment_status;

                /*
|--------------------------------------------------------------------------
| Restrict Shipping Administrators to Delivery Operations
|--------------------------------------------------------------------------
*/

if (!$canManageOrders) {

    $shippingSourceStatuses = [

        FulfillmentStatus::Packed,
        FulfillmentStatus::AwaitingDispatch,
        FulfillmentStatus::Shipped,
        FulfillmentStatus::OutForDelivery,
        FulfillmentStatus::DeliveryFailed,
        FulfillmentStatus::Delivered,

    ];

    $shippingTargetStatuses = [

        FulfillmentStatus::AwaitingDispatch,
        FulfillmentStatus::Shipped,
        FulfillmentStatus::OutForDelivery,
        FulfillmentStatus::Delivered,
        FulfillmentStatus::DeliveryFailed,

    ];

    if (
        !in_array(
            $previousStatus,
            $shippingSourceStatuses,
            true
        )

        || !in_array(
            $newStatus,
            $shippingTargetStatuses,
            true
        )
    ) {

        throw new AuthorizationException(
            'You are not authorized to perform this fulfillment operation.'
        );

    }
}

            /*
             * Repeated requests for the current valid status
             * should not create duplicate history records.
             */

            if (
                $previousStatus === $newStatus
                && in_array(
                    $lockedOrder->status,
                    [
                        OrderStatus::Confirmed,
                        OrderStatus::Processing,
                        OrderStatus::Completed,
                    ],
                    true
                )
            ) {
                return $lockedOrder;
            }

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

            $allowed = self::FULFILLMENT_TRANSITIONS[$previousStatus->value] ?? [];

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

            $reason = trim($reason ?? '');

            if (mb_strlen($reason) > 500) {

                throw ValidationException::withMessages([

                    'reason' =>
                    'The reason must not exceed 500 characters.',

                ]);
            }

            if (
                $newStatus === FulfillmentStatus::DeliveryFailed
                && $reason === ''
            ) {

                throw ValidationException::withMessages([

                    'reason' =>
                    'Please provide a reason for the unsuccessful delivery.',

                ]);
            }

            /*
|--------------------------------------------------------------------------
| Require Courier Before Dispatch
|--------------------------------------------------------------------------
*/

if (
    in_array(
        $newStatus,
        [
            FulfillmentStatus::Shipped,
            FulfillmentStatus::OutForDelivery,
        ],
        true
    )

    && trim($lockedOrder->courier_name ?? '') === ''
) {

    throw ValidationException::withMessages([

        'courier_name' =>
            'Assign a delivery partner through Shipping Management before dispatching this order.',

    ]);

}

            $previousOrderStatus =
                $lockedOrder->status;

            $lockedOrder->fulfillment_status =
                $newStatus;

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

            /*
            |--------------------------------------------------------------------------
            | Record Fulfillment History
            |--------------------------------------------------------------------------
            */

            $this->recordHistory(

                order: $lockedOrder,

                statusType: 'fulfillment',

                previousStatus: $previousStatus->value,

                newStatus: $newStatus->value,

                actor: $actor,

                actorType: 'admin',

                reason: $reason !== ''
                    ? $reason
                    : null,

                customerMessage: $this->customerMessage($newStatus),

                customerVisible: true

            );

            /*
            |--------------------------------------------------------------------------
            | Record Main Order Status Change
            |--------------------------------------------------------------------------
            */

            if (
                $previousOrderStatus
                !== $lockedOrder->status
            ) {

                $this->recordHistory(

                    order: $lockedOrder,

                    statusType: 'order',

                    previousStatus: $previousOrderStatus->value,

                    newStatus: $lockedOrder->status->value,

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
    | Record Order Creation
    |--------------------------------------------------------------------------
    */

    public function recordOrderCreated(
        Order $order
    ): void {

        $this->requireTransaction();

        if (
            !$order->exists
            || $order->status !== OrderStatus::AwaitingPayment
            || $order->payment_status !== PaymentStatus::Unpaid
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

            customerMessage: 'Your order has been created and is awaiting payment.',

            customerVisible: true

        );
    }

    /*
    |--------------------------------------------------------------------------
    | Record Successful Payment Confirmation
    |--------------------------------------------------------------------------
    */

    public function recordPaymentConfirmed(
        Order $order,
        Payment $payment,
        OrderStatus $previousOrderStatus,
        PaymentStatus $previousPaymentStatus
    ): void {

        $this->requireTransaction();

        if (
            !$order->exists
            || !$payment->exists
            || (int) $payment->order_id !== (int) $order->id
            || (int) $payment->user_id !== (int) $order->user_id
        ) {

            throw new LogicException(
                'Payment does not belong to this order.'
            );
        }

        if (
            $previousOrderStatus
            !== OrderStatus::AwaitingPayment

            || !in_array(
                $previousPaymentStatus,
                [
                    PaymentStatus::Unpaid,
                    PaymentStatus::Pending,
                    PaymentStatus::Failed,
                ],
                true
            )
        ) {

            throw new LogicException(
                'Invalid previous order payment state.'
            );
        }

        if (
            $order->status !== OrderStatus::Confirmed

            || $order->payment_status !== PaymentStatus::Paid

            || !$order->isPaid()

            || !$payment->isSuccessful()

            || !$payment->isVerified()

            || !$payment->isApplied()

            || $payment->isUnderReview()

            || $payment->currency !== $order->currency

            || (int) $payment->amount_minor
            !== (int) $order->total_minor

            || (int) $payment->paid_minor
            !== (int) $order->total_minor

            || (int) $payment->refunded_minor !== 0

            || (int) $order->refunded_minor !== 0

            || !$order->paid_at

            || !$order->confirmed_at
        ) {

            throw new LogicException(
                'Payment confirmation history requires a fully verified and applied payment.'
            );
        }

        $metadata = [

            'payment_public_id' =>
            $payment->public_id,

            'payment_reference' =>
            $payment->reference,

            'provider' =>
            $payment->provider,

            'environment' =>
            $payment->environment,

            'amount_minor' =>
            (int) $payment->paid_minor,

            'currency' =>
            $payment->currency,

        ];

        /*
        |--------------------------------------------------------------------------
        | Record Payment Status
        |--------------------------------------------------------------------------
        */

        $this->recordHistory(

            order: $order,

            statusType: 'payment',

            previousStatus: $previousPaymentStatus->value,

            newStatus: PaymentStatus::Paid->value,

            actorType: 'system',

            customerMessage: 'Your payment has been successfully verified and received.',

            customerVisible: true,

            metadata: $metadata

        );

        /*
        |--------------------------------------------------------------------------
        | Record Order Confirmation
        |--------------------------------------------------------------------------
        */

        $this->recordHistory(

            order: $order,

            statusType: 'order',

            previousStatus: $previousOrderStatus->value,

            newStatus: OrderStatus::Confirmed->value,

            actorType: 'system',

            customerMessage: 'Your VTB order has been confirmed. We will begin preparing your items shortly.',

            customerVisible: true,

            metadata: $metadata

        );
    }

    /*
    |--------------------------------------------------------------------------
    | Record Expired Order
    |--------------------------------------------------------------------------
    |
    | This method only records an expiry that has already
    | been safely completed by OrderExpiryService.
    |
    | It does not release inventory or change payment status.
    |
    */

    public function recordOrderExpired(
        Order $order,
        OrderStatus $previousOrderStatus,
        string $reason
    ): void {

        $this->requireTransaction();

        $reason = trim($reason);

        if (
            !$order->exists

            || $previousOrderStatus
            !== OrderStatus::AwaitingPayment

            || $order->status
            !== OrderStatus::Expired

            || $order->fulfillment_status
            !== FulfillmentStatus::Unfulfilled

            || !$order->expires_at

            || $order->expires_at->isFuture()

            || (int) $order->paid_minor !== 0

            || (int) $order->refunded_minor !== 0

            || !in_array(
                $order->payment_status,
                [
                    PaymentStatus::Unpaid,
                    PaymentStatus::Failed,
                ],
                true
            )

            || $reason === ''

            || mb_strlen($reason) > 500
        ) {

            throw new LogicException(
                'Invalid order expiry state.'
            );
        }

        /*
         * Orders with payment attempts are not eligible
         * for this automatic unpaid-expiry history path.
         */

        if ($order->payments()->exists()) {

            throw new LogicException(
                'Orders with payment attempts require reconciliation.'
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Confirm Inventory Is No Longer Reserved
        |--------------------------------------------------------------------------
        */

        $items = $order->items()
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $reservations = $order
            ->inventoryReservations()
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        if (
            $items->isEmpty()
            || $items->count() !== $reservations->count()
        ) {

            throw new LogicException(
                'Order reservation coverage is incomplete.'
            );
        }

        $reservationsByItem =
            $reservations->keyBy('order_item_id');

        foreach ($items as $item) {

            $reservation =
                $reservationsByItem->get($item->id);

            if (
                !$reservation

                || $reservation->status->value !== 'expired'

                || (int) $reservation->quantity
                !== (int) $item->quantity

                || (int) $reservation->product_variant_id
                !== (int) $item->product_variant_id

                || !$reservation->released_at
            ) {

                throw new LogicException(
                    'Order inventory has not been safely released.'
                );
            }
        }

        /*
        |--------------------------------------------------------------------------
        | Prevent Duplicate Expiry History
        |--------------------------------------------------------------------------
        */

        $existingHistory = OrderStatusHistory::query()

            ->where('order_id', $order->id)

            ->where('status_type', 'order')

            ->where(
                'new_status',
                OrderStatus::Expired->value
            )

            ->exists();

        if ($existingHistory) {
            return;
        }

        /*
        |--------------------------------------------------------------------------
        | Record Expiry
        |--------------------------------------------------------------------------
        */

        $this->recordHistory(

            order: $order,

            statusType: 'order',

            previousStatus: $previousOrderStatus->value,

            newStatus: OrderStatus::Expired->value,

            actorType: 'system',

            reason: $reason,

            customerMessage: 'Your checkout reservation has expired. Your items have been released and you can start a new checkout, subject to availability.',

            customerVisible: true,

            metadata: [

                'reservation_expired_at' =>
                $order->expires_at->toIso8601String(),

                'inventory_released' => true,

                'payment_received' => false,

            ]

        );
    }




    /*
|--------------------------------------------------------------------------
| Record Unpaid Order Cancellation
|--------------------------------------------------------------------------
*/

    public function recordOrderCancelled(
        Order $order,
        User $actor,
        string $reason
    ): void {

        $this->requireTransaction();

        $reason = trim($reason);

        if (
            !$order->exists

            || !$actor->hasAdminPermission('orders.manage')

            || $order->status !== OrderStatus::Cancelled

            || $order->fulfillment_status
            !== FulfillmentStatus::Cancelled

            || !in_array(
                $order->payment_status,
                [
                    PaymentStatus::Unpaid,
                    PaymentStatus::Failed,
                ],
                true
            )

            || (int) $order->paid_minor !== 0

            || (int) $order->refunded_minor !== 0

            || !$order->cancelled_at

            || $reason === ''

            || mb_strlen($reason) > 500

            || $order->cancellation_reason !== $reason

            || $order->payments()->exists()
        ) {

            throw new LogicException(
                'Invalid unpaid order cancellation state.'
            );
        }

        /*
    |--------------------------------------------------------------------------
    | Confirm Inventory Release
    |--------------------------------------------------------------------------
    */

        $items = $order->items()
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $reservations = $order
            ->inventoryReservations()
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        if (
            $items->isEmpty()
            || $items->count() !== $reservations->count()
        ) {

            throw new LogicException(
                'Order reservation coverage is incomplete.'
            );
        }

        $reservationsByItem =
            $reservations->keyBy('order_item_id');

        foreach ($items as $item) {

            $reservation =
                $reservationsByItem->get($item->id);

            if (
                !$reservation

                || $reservation->status->value !== 'released'

                || (int) $reservation->quantity
                !== (int) $item->quantity

                || (int) $reservation->product_variant_id
                !== (int) $item->product_variant_id

                || !$reservation->released_at
            ) {

                throw new LogicException(
                    'Cancelled order inventory has not been safely released.'
                );
            }
        }

        /*
    |--------------------------------------------------------------------------
    | Prevent Duplicate Cancellation History
    |--------------------------------------------------------------------------
    */

        $existingHistory = OrderStatusHistory::query()
            ->where('order_id', $order->id)
            ->where('status_type', 'order')
            ->where(
                'new_status',
                OrderStatus::Cancelled->value
            )
            ->exists();

        if ($existingHistory) {
            return;
        }

        /*
    |--------------------------------------------------------------------------
    | Record Main Order Cancellation
    |--------------------------------------------------------------------------
    */

        $this->recordHistory(

            order: $order,

            statusType: 'order',

            previousStatus: OrderStatus::AwaitingPayment->value,

            newStatus: OrderStatus::Cancelled->value,

            actor: $actor,

            actorType: 'admin',

            reason: $reason,

            customerMessage: 'Your order has been cancelled. No payment was received for this order.',

            customerVisible: true,

            metadata: [
                'inventory_released' => true,
                'payment_received' => false,
                'cancelled_at' =>
                $order->cancelled_at->toIso8601String(),
            ]

        );

        /*
    |--------------------------------------------------------------------------
    | Record Fulfillment Cancellation
    |--------------------------------------------------------------------------
    */

        $this->recordHistory(

            order: $order,

            statusType: 'fulfillment',

            previousStatus: FulfillmentStatus::Unfulfilled->value,

            newStatus: FulfillmentStatus::Cancelled->value,

            actor: $actor,

            actorType: 'admin',

            customerVisible: false

        );
    }

    /*
    |--------------------------------------------------------------------------
    | Append-Only Order History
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

        $this->requireTransaction();

        if (!$order->exists) {

            throw new LogicException(
                'Order history requires a persisted order.'
            );
        }

        if (
            !in_array(
                $statusType,
                [
                    'order',
                    'payment',
                    'fulfillment',
                ],
                true
            )
        ) {

            throw new LogicException(
                'Invalid order history status type.'
            );
        }

        $history = new OrderStatusHistory();

        $history->order_id =
            $order->id;

        $history->changed_by =
            $actor?->id;

        $history->actor_type =
            $actorType;

        $history->actor_name =
            $actor?->name;

        $history->status_type =
            $statusType;

        $history->previous_status =
            $previousStatus;

        $history->new_status =
            $newStatus;

        $history->reason =
            $reason;

        $history->customer_message =
            $customerMessage;

        $history->is_customer_visible =
            $customerVisible;

        $history->metadata =
            $metadata ?: null;

        $history->created_at =
            now();

        $history->saveOrFail();

        return $history;
    }

    /*
    |--------------------------------------------------------------------------
    | Require Database Transaction
    |--------------------------------------------------------------------------
    */

    private function requireTransaction(): void
    {
        if (DB::transactionLevel() === 0) {

            throw new LogicException(
                'Order status history requires a database transaction.'
            );
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Customer-Facing Fulfillment Messages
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

            'Your order has been shipped.',

            FulfillmentStatus::OutForDelivery =>

            'Your order is on its way to you.',

            FulfillmentStatus::Delivered =>

            'Your VTB order has been successfully delivered. Thank you for shopping with us.',

            FulfillmentStatus::DeliveryFailed =>

            'We were unable to complete your delivery. Our team will contact you to arrange the next steps.',

            FulfillmentStatus::Returned =>

            'Your order has been returned.',

            FulfillmentStatus::Cancelled =>

            'Your order fulfillment has been cancelled.',
        };
    }
}
