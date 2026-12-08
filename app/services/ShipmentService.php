<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\FulfillmentStatus;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Illuminate\Auth\Access\AuthorizationException;
use Closure;

class ShipmentService
{
    public function __construct(
        private readonly OrderStatusService $orderStatusService,
        private readonly AdminAuditService $auditService
    ) {}

    /*
    |--------------------------------------------------------------------------
    | Supported Shipment Statuses
    |--------------------------------------------------------------------------
    */

    public const SHIPMENT_STATUSES = [

        FulfillmentStatus::Preparing,

        FulfillmentStatus::Packed,

        FulfillmentStatus::AwaitingDispatch,

        FulfillmentStatus::Shipped,

        FulfillmentStatus::OutForDelivery,

        FulfillmentStatus::Delivered,

        FulfillmentStatus::DeliveryFailed,

    ];

    private const TRACKING_EDITABLE_STATUSES = [

        FulfillmentStatus::Packed,

        FulfillmentStatus::AwaitingDispatch,

        FulfillmentStatus::Shipped,

        FulfillmentStatus::OutForDelivery,

        FulfillmentStatus::DeliveryFailed,

    ];

    private const DELIVERY_TRANSITIONS = [

        FulfillmentStatus::AwaitingDispatch,

        FulfillmentStatus::Shipped,

        FulfillmentStatus::OutForDelivery,

        FulfillmentStatus::Delivered,

        FulfillmentStatus::DeliveryFailed,

    ];

    /*
    |--------------------------------------------------------------------------
    | Secure Shipment Transaction
    |--------------------------------------------------------------------------
    */

    private function execute(
        User $admin,
        Order $order,
        Closure $callback
    ): mixed {

        return DB::transaction(function () use (
            $admin,
            $order,
            $callback
        ) {

            $actor = User::query()
                ->whereKey($admin->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (
                !$actor->hasAdminPermission('shipping.manage')

                || (int) $actor->security_version
                    !== (int) $admin->security_version
            ) {

                throw new AuthorizationException(
                    'You are not authorized to manage shipments.'
                );

            }

            $lockedOrder = Order::query()
                ->whereKey($order->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (
                !in_array(
                    $lockedOrder->fulfillment_status,
                    self::SHIPMENT_STATUSES,
                    true
                )
            ) {

                throw ValidationException::withMessages([
                    'shipment' =>
                        'This order is not available for shipment management.',
                ]);

            }

            return $callback(
                $actor,
                $lockedOrder
            );

        }, 3);
    }

    /*
    |--------------------------------------------------------------------------
    | Determine Whether Tracking Can Be Edited
    |--------------------------------------------------------------------------
    */

    public function canEditTracking(
        Order $order
    ): bool {

        return $order->isPaid()

            && in_array(
                $order->status,
                [
                    OrderStatus::Confirmed,
                    OrderStatus::Processing,
                ],
                true
            )

            && in_array(
                $order->fulfillment_status,
                self::TRACKING_EDITABLE_STATUSES,
                true
            );
    }

    /*
    |--------------------------------------------------------------------------
    | Available Shipment Transitions
    |--------------------------------------------------------------------------
    */

    public function availableTransitions(
        Order $order
    ): array {

        return array_values(
            array_filter(

                $this->orderStatusService
                    ->availableFulfillmentTransitions($order),

                fn (FulfillmentStatus $status): bool =>
                    in_array(
                        $status,
                        self::DELIVERY_TRANSITIONS,
                        true
                    )

            )
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Assign Courier and Tracking Information
    |--------------------------------------------------------------------------
    */

    public function updateTracking(
        User $admin,
        Order $order,
        array $data
    ): Order {

        $validated = Validator::make($data, [

            'courier_name' => [
                'required',
                'string',
                'max:150',
            ],

            'tracking_number' => [
                'nullable',
                'string',
                'max:150',
            ],

            'tracking_url' => [
                'nullable',
                'string',
                'max:2048',
                'url:https',
            ],

        ])->validate();

        $courier = trim(
            $validated['courier_name']
        );

        $trackingNumber = trim(
            $validated['tracking_number'] ?? ''
        );

        $trackingUrl = trim(
            $validated['tracking_url'] ?? ''
        );

        if ($courier === '') {

            throw ValidationException::withMessages([
                'courier_name' =>
                    'Please enter the delivery partner name.',
            ]);

        }

        if (
            $trackingUrl !== ''
            && $trackingNumber === ''
        ) {

            throw ValidationException::withMessages([
                'tracking_number' =>
                    'A tracking number is required when providing a tracking URL.',
            ]);

        }

        if ($trackingUrl !== '') {

            $parts = parse_url($trackingUrl);

            if (
                !$parts

                || strtolower($parts['scheme'] ?? '') !== 'https'

                || empty($parts['host'])

                || isset($parts['user'])

                || isset($parts['pass'])
            ) {

                throw ValidationException::withMessages([
                    'tracking_url' =>
                        'Please provide a valid HTTPS tracking URL.',
                ]);

            }
        }

        return $this->execute(

            $admin,

            $order,

            function (
                User $actor,
                Order $lockedOrder
            ) use (
                $courier,
                $trackingNumber,
                $trackingUrl
            ) {

                if (!$this->canEditTracking($lockedOrder)) {

                    throw ValidationException::withMessages([
                        'shipment' =>
                            'Tracking information cannot be modified in the current order state.',
                    ]);

                }

                $before = [

                    'courier_name' =>
                        $lockedOrder->courier_name,

                    'tracking_number' =>
                        $lockedOrder->tracking_number,

                    'tracking_url' =>
                        $lockedOrder->tracking_url,

                ];

                $after = [

                    'courier_name' => $courier,

                    'tracking_number' =>
                        $trackingNumber !== ''
                            ? $trackingNumber
                            : null,

                    'tracking_url' =>
                        $trackingUrl !== ''
                            ? $trackingUrl
                            : null,

                ];

                if ($before === $after) {

                    return $lockedOrder;

                }

                $lockedOrder->courier_name =
                    $after['courier_name'];

                $lockedOrder->tracking_number =
                    $after['tracking_number'];

                $lockedOrder->tracking_url =
                    $after['tracking_url'];

                $lockedOrder->saveOrFail();

                $this->auditService->record(

                    actor: $actor,

                    action: 'shipping.tracking.updated',

                    description:
                        'Updated shipment tracking for order '
                        . $lockedOrder->order_number,

                    metadata: [

                        'order_id' => $lockedOrder->id,

                        'order_public_id' =>
                            $lockedOrder->public_id,

                        'before' => $before,

                        'after' => $after,

                    ]

                );

                return $lockedOrder->refresh();

            }

        );
    }

    /*
    |--------------------------------------------------------------------------
    | Update Shipment Status
    |--------------------------------------------------------------------------
    */

    public function updateStatus(
        User $admin,
        Order $order,
        FulfillmentStatus $newStatus,
        ?string $reason = null
    ): Order {

        return $this->execute(

            $admin,

            $order,

            function (
                User $actor,
                Order $lockedOrder
            ) use (
                $newStatus,
                $reason
            ) {

                if (
                    !in_array(
                        $newStatus,
                        self::DELIVERY_TRANSITIONS,
                        true
                    )
                ) {

                    throw ValidationException::withMessages([
                        'fulfillment_status' =>
                            'The selected shipment status is not supported.',
                    ]);

                }

                if (!$lockedOrder->isPaid()) {

                    throw ValidationException::withMessages([
                        'payment' =>
                            'Only fully paid orders can be shipped.',
                    ]);

                }

                $previousStatus =
                    $lockedOrder->fulfillment_status;

                if (
                    $previousStatus !== $newStatus

                    && !in_array(
                        $newStatus,
                        $this->availableTransitions($lockedOrder),
                        true
                    )
                ) {

                    throw ValidationException::withMessages([
                        'fulfillment_status' =>
                            'The requested shipment transition is not allowed.',
                    ]);

                }

                /*
                 * Courier assignment is required before dispatch.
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

                    && trim(
                        $lockedOrder->courier_name ?? ''
                    ) === ''
                ) {

                    throw ValidationException::withMessages([
                        'courier_name' =>
                            'Assign a delivery partner before dispatching this order.',
                    ]);

                }

                $updatedOrder =
                    $this->orderStatusService
                        ->updateFulfillment(

                            order: $lockedOrder,

                            newStatus: $newStatus,

                            admin: $actor,

                            reason: $reason

                        );

                if (
                    $previousStatus
                    !== $updatedOrder->fulfillment_status
                ) {

                    $this->auditService->record(

                        actor: $actor,

                        action: 'shipping.status.updated',

                        description:
                            'Updated shipment status for order '
                            . $updatedOrder->order_number,

                        metadata: [

                            'order_id' =>
                                $updatedOrder->id,

                            'order_public_id' =>
                                $updatedOrder->public_id,

                            'previous_status' =>
                                $previousStatus->value,

                            'new_status' =>
                                $updatedOrder
                                    ->fulfillment_status
                                    ->value,

                            'reason' =>
                                trim($reason ?? '') ?: null,

                        ]

                    );

                }

                return $updatedOrder;

            }

        );
    }
}