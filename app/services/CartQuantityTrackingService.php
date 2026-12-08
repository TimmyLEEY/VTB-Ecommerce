<?php

namespace App\Services;

use App\Models\CartItem;
use LogicException;

class CartQuantityTrackingService
{
    public function remainingQuantity(
        CartItem $cartItem,
        array $snapshotItem,
        int $snapshotVersion
    ): int {

        $currentQuantity = (int) $cartItem->quantity;

        $purchasedQuantity = filter_var(
            $snapshotItem['quantity'] ?? null,
            FILTER_VALIDATE_INT,
            [
                'options' => [
                    'min_range' => 1,
                ],
            ]
        );

        if (
            $currentQuantity < 1
            || $purchasedQuantity === false
        ) {
            throw new LogicException(
                'Invalid shopping bag cleanup quantity.'
            );
        }

        $currentRemovedTotal = filter_var(
            $cartItem->removed_quantity_total,
            FILTER_VALIDATE_INT,
            [
                'options' => [
                    'min_range' => 0,
                ],
            ]
        );

        if ($currentRemovedTotal === false) {
            throw new LogicException(
                'Invalid shopping bag removal counter.'
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Historical Version 1 Snapshots
        |--------------------------------------------------------------------------
        */

        if ($snapshotVersion === 1) {

            // Historical removal information is unavailable.
            // Preserve the item rather than risk deleting new products.

            return $currentQuantity;
        }

        /*
        |--------------------------------------------------------------------------
        | Version 2 Snapshots
        |--------------------------------------------------------------------------
        */

        if ($snapshotVersion !== 2) {

            throw new LogicException(
                'Unsupported shopping bag snapshot version.'
            );
        }

        if (
            !array_key_exists(
                'removed_quantity_total',
                $snapshotItem
            )
        ) {
            throw new LogicException(
                'Shopping bag snapshot removal counter is missing.'
            );
        }

        $originalRemovedTotal = filter_var(
            $snapshotItem['removed_quantity_total'],
            FILTER_VALIDATE_INT,
            [
                'options' => [
                    'min_range' => 0,
                ],
            ]
        );

        if (
            $originalRemovedTotal === false

            || $currentRemovedTotal < $originalRemovedTotal
        ) {

            throw new LogicException(
                'Shopping bag removal history is invalid.'
            );
        }

        $removedSinceCheckout =
            $currentRemovedTotal - $originalRemovedTotal;

        $purchasedQuantityRemaining = max(
            0,
            $purchasedQuantity - $removedSinceCheckout
        );

        return max(
            0,
            $currentQuantity - $purchasedQuantityRemaining
        );
    }
}