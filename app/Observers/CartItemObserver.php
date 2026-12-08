<?php

namespace App\Observers;

use App\Models\CartItem;
use LogicException;

class CartItemObserver
{
    public function updating(CartItem $cartItem): void
    {
        if (!$cartItem->isDirty('quantity')) {
            return;
        }

        $previousQuantity = (int) $cartItem
            ->getRawOriginal('quantity');

        $currentQuantity = (int) $cartItem->quantity;

        $previousRemovedTotal = (int) $cartItem
            ->getRawOriginal('removed_quantity_total');

        if (
            $previousQuantity < 1
            || $currentQuantity < 1
            || $previousRemovedTotal < 0
        ) {
            throw new LogicException(
                'Invalid shopping bag quantity tracking state.'
            );
        }

        $removedQuantity = max(
            0,
            $previousQuantity - $currentQuantity
        );

        if (
            $previousRemovedTotal >
            PHP_INT_MAX - $removedQuantity
        ) {
            throw new LogicException(
                'Shopping bag quantity tracking overflow.'
            );
        }

        $cartItem->removed_quantity_total =
            $previousRemovedTotal + $removedQuantity;
    }
}