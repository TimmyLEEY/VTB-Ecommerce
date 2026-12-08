<?php

namespace App\Services;

use App\Models\Cart;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use LogicException;

class OrderCartCleanupService
{
    public function __construct(
        private readonly CartQuantityTrackingService $quantityTrackingService
    ) {}

    public function clean(Order $order): bool
    {
        return DB::transaction(function () use ($order) {

            /*
            |--------------------------------------------------------------------------
            | Lock Customer Account
            |--------------------------------------------------------------------------
            */

            $customer = User::query()
                ->whereKey($order->user_id)
                ->lockForUpdate()
                ->first();

            if (!$customer) {
                return false;
            }

            /*
            |--------------------------------------------------------------------------
            | Lock Order
            |--------------------------------------------------------------------------
            */

            $lockedOrder = Order::query()
                ->whereKey($order->id)
                ->where('user_id', $customer->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (
                !$lockedOrder->isPaid()
                || !$lockedOrder->confirmed_at
            ) {
                return false;
            }

            /*
             * Prevent duplicate shopping bag cleanup.
             */

            if ($lockedOrder->cart_cleaned_at) {
                return true;
            }

            /*
            |--------------------------------------------------------------------------
            | Validate Applied Payment
            |--------------------------------------------------------------------------
            */

            $payment = $lockedOrder->payments()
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
                return false;
            }

            /*
            |--------------------------------------------------------------------------
            | Retrieve Original Shopping Bag Snapshot
            |--------------------------------------------------------------------------
            */

            $snapshot = $lockedOrder->cart_snapshot;

            if (is_string($snapshot)) {

                $snapshot = json_decode(
                    $snapshot,
                    true,
                    512,
                    JSON_THROW_ON_ERROR
                );
            }

            /*
             * Never remove current shopping bag items
             * for historical orders without snapshots.
             */

            if ($snapshot === null) {
                return false;
            }

            if (
                !is_array($snapshot)

                || empty($snapshot['cart_id'])

                || !isset($snapshot['items'])

                || !is_array($snapshot['items'])

                || empty($snapshot['items'])
            ) {

                throw new LogicException(
                    'Invalid order cart snapshot.'
                );
            }

            /*
            |--------------------------------------------------------------------------
            | Validate Snapshot Version
            |--------------------------------------------------------------------------
            */

            $snapshotVersion = filter_var(
                $snapshot['version'] ?? 1,
                FILTER_VALIDATE_INT
            );

            if (
                !in_array(
                    $snapshotVersion,
                    [1, 2],
                    true
                )
            ) {

                throw new LogicException(
                    'Unsupported shopping bag snapshot version.'
                );
            }

            $cartId = $this->positiveInteger(
                $snapshot['cart_id']
            );

            /*
            |--------------------------------------------------------------------------
            | Validate Snapshot Against Purchased Items
            |--------------------------------------------------------------------------
            */

            $expected = [];

            foreach ($lockedOrder->items as $orderItem) {

                $variantId = $this->positiveInteger(
                    $orderItem->product_variant_id
                );

                $quantity = $this->positiveInteger(
                    $orderItem->quantity
                );

                $expected[$variantId] =
                    ($expected[$variantId] ?? 0)
                    + $quantity;
            }

            $actual = [];

            $seenItemIds = [];

            foreach ($snapshot['items'] as $item) {

                if (!is_array($item)) {

                    throw new LogicException(
                        'Invalid cart snapshot item.'
                    );
                }

                $itemId = $this->positiveInteger(
                    $item['cart_item_id'] ?? null
                );

                $variantId = $this->positiveInteger(
                    $item['product_variant_id'] ?? null
                );

                $quantity = $this->positiveInteger(
                    $item['quantity'] ?? null
                );

                if (isset($seenItemIds[$itemId])) {

                    throw new LogicException(
                        'Duplicate shopping bag snapshot item.'
                    );
                }

                /*
                 * Version 2 snapshots must contain
                 * valid cumulative removal information.
                 */

                if ($snapshotVersion === 2) {

                    $removedTotal = filter_var(

                        $item['removed_quantity_total'] ?? null,

                        FILTER_VALIDATE_INT,

                        [
                            'options' => [
                                'min_range' => 0,
                            ],
                        ]

                    );

                    if ($removedTotal === false) {

                        throw new LogicException(
                            'Invalid snapshot removal counter.'
                        );
                    }
                }

                $seenItemIds[$itemId] = true;

                $actual[$variantId] =
                    ($actual[$variantId] ?? 0)
                    + $quantity;
            }

            ksort($expected);

            ksort($actual);

            if ($expected !== $actual) {

                throw new LogicException(
                    'Cart snapshot does not match purchased items.'
                );
            }

            /*
            |--------------------------------------------------------------------------
            | Historical Version 1 Compatibility
            |--------------------------------------------------------------------------
            |
            | Version 1 snapshots do not contain reliable
            | quantity removal history.
            |
            | Preserve current shopping bag contents.
            |
            */

            if ($snapshotVersion === 1) {

                return $this->markCleaned(
                    $lockedOrder
                );
            }

            /*
            |--------------------------------------------------------------------------
            | Lock Original Shopping Bag
            |--------------------------------------------------------------------------
            */

            $cart = Cart::query()

                ->whereKey($cartId)

                ->where('user_id', $customer->id)

                ->lockForUpdate()

                ->first();

            /*
             * Original shopping bag no longer exists.
             * Never modify a replacement shopping bag.
             */

            if (!$cart) {

                return $this->markCleaned(
                    $lockedOrder
                );
            }

            /*
            |--------------------------------------------------------------------------
            | Lock Original Shopping Bag Items
            |--------------------------------------------------------------------------
            */

            $items = $cart->items()

                ->whereIn(
                    'id',
                    array_keys($seenItemIds)
                )

                ->orderBy('id')

                ->lockForUpdate()

                ->get()

                ->keyBy('id');

            /*
            |--------------------------------------------------------------------------
            | Deduct Remaining Purchased Quantities
            |--------------------------------------------------------------------------
            */

            $cartChanged = false;

            foreach ($snapshot['items'] as $snapshotItem) {

                $item = $items->get(
                    (int) $snapshotItem['cart_item_id']
                );

                /*
                 * Customer already removed this item.
                 * Newly created items must remain untouched.
                 */

                if (!$item) {
                    continue;
                }

                if (
                    (int) $item->product_variant_id
                    !== (int) $snapshotItem['product_variant_id']
                ) {

                    throw new LogicException(
                        'Cart item variant identity mismatch.'
                    );
                }

                $currentQuantity = (int) $item->quantity;

                /*
                 * Account for quantities removed
                 * after the original checkout.
                 */

                $remainingQuantity =
                    $this->quantityTrackingService
                        ->remainingQuantity(

                            $item,

                            $snapshotItem,

                            $snapshotVersion

                        );

                /*
                 * No purchased quantities remain.
                 */

                if (
                    $remainingQuantity === $currentQuantity
                ) {
                    continue;
                }

                if (
                    $remainingQuantity < 0

                    || $remainingQuantity > $currentQuantity
                ) {

                    throw new LogicException(
                        'Invalid shopping bag cleanup result.'
                    );
                }

                /*
                 * Remove fully purchased shopping bag items.
                 */

                if ($remainingQuantity === 0) {

                    if (!$item->delete()) {

                        throw new LogicException(
                            'Unable to remove purchased shopping bag item.'
                        );
                    }

                } else {

                    /*
                     * Preserve newly added quantities.
                     */

                    $item->forceFill([

                        'quantity' => $remainingQuantity,

                    ])->saveOrFail();
                }

                $cartChanged = true;
            }

            /*
             * Only update the shopping bag timestamp
             * when its contents actually changed.
             */

            if ($cartChanged) {

                if (!$cart->touch()) {

                    throw new LogicException(
                        'Unable to update shopping bag timestamp.'
                    );
                }
            }

            /*
            |--------------------------------------------------------------------------
            | Mark Cleanup Completed
            |--------------------------------------------------------------------------
            */

            return $this->markCleaned(
                $lockedOrder
            );

        }, 3);
    }

    /*
    |--------------------------------------------------------------------------
    | Mark Shopping Bag Cleanup Completed
    |--------------------------------------------------------------------------
    */

    private function markCleaned(
        Order $order
    ): bool {

        $order->forceFill([

            'cart_cleaned_at' => now(),

        ])->saveOrFail();

        return true;
    }

    /*
    |--------------------------------------------------------------------------
    | Validate Positive Integer
    |--------------------------------------------------------------------------
    */

    private function positiveInteger(
        mixed $value
    ): int {

        $validated = filter_var(

            $value,

            FILTER_VALIDATE_INT,

            [
                'options' => [
                    'min_range' => 1,
                ],
            ]

        );

        if ($validated === false) {

            throw new LogicException(
                'Invalid shopping bag snapshot identity or quantity.'
            );
        }

        return $validated;
    }
}