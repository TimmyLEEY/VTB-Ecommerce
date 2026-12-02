<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\InventoryReservationStatus;
use App\Enums\InventoryMovementType;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\ProductVariant;
use App\Models\InventoryReservation;
use App\Models\InventoryMovement;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\Auth\Access\AuthorizationException;
use LogicException;

class InventoryService
{
    /*
    |--------------------------------------------------------------------------
    | Reserve stock for an order
    |--------------------------------------------------------------------------
    */

    public function reserveOrder(Order $order): Collection
    {
        return DB::transaction(function () use ($order) {

            $lockedOrder = $this->lockOrder($order);

            if (
                $lockedOrder->status !== OrderStatus::AwaitingPayment ||
                $lockedOrder->payment_status !== PaymentStatus::Unpaid ||
                !$lockedOrder->expires_at ||
                $lockedOrder->expires_at->isPast()
            ) {
                $this->fail(
                    'This order is not eligible for stock reservation.'
                );
            }

            $items = $this->lockOrderItems($lockedOrder);

            if ($items->isEmpty()) {
                $this->fail('This order contains no products.');
            }

            $variants = $this->lockVariants(
                $items->pluck('product_variant_id')->all()
            );

            foreach ($variants as $variant) {
                $this->assertInventory($variant);
            }

            $existing = $this->lockReservations($lockedOrder);

            if ($existing->isNotEmpty()) {

                $this->assertReservationCoverage(
                    $items,
                    $existing
                );

                if ($existing->every(
                    fn($reservation) =>
                    $reservation->isActive()
                        && !$reservation->isPastExpiry()
                )) {
                    return $existing;
                }

                $this->fail(
                    'This order already has finalized or expired reservations.'
                );
            }



            $reservations = collect();

            foreach ($items as $item) {

                $variant = $variants->get(
                    $item->product_variant_id
                );

                if (!$variant) {
                    $this->fail(
                        'A product in your order is no longer available.'
                    );
                }

                $this->assertInventory($variant);

                $product = $variant->product;

                if (
                    !$variant->is_active ||
                    !$product ||
                    !$product->is_active ||
                    !$product->category?->is_active ||
                    (int) $product->id !== (int) $item->product_id
                ) {
                    $this->fail(
                        "{$item->product_name} is no longer available."
                    );
                }

                $quantity = (int) $item->quantity;

                if (
                    $quantity < 1 ||
                    $quantity > config(
                        'checkout.maximum_quantity_per_variant',
                        100
                    )
                ) {
                    $this->fail('Invalid product quantity.');
                }

                if ($variant->available_stock < $quantity) {
                    $this->fail(
                        "Insufficient stock for {$item->product_name}."
                    );
                }

                $this->ensureOpeningBalance($variant);

                $reservation = new InventoryReservation();

                $reservation->public_id = (string) Str::uuid();

                $reservation->order_id = $lockedOrder->id;

                $reservation->order_item_id = $item->id;

                $reservation->product_variant_id = $variant->id;

                $reservation->quantity = $quantity;

                $reservation->status =
                    InventoryReservationStatus::Active;

                $reservation->reserved_at = now();

                $reservation->expires_at =
                    $lockedOrder->expires_at;

                $reservation->saveOrFail();

                $this->applyMovement(
                    variant: $variant,
                    type: InventoryMovementType::Reservation,
                    stockChange: 0,
                    reservedChange: $quantity,
                    idempotencyKey: "reservation:{$reservation->id}:reserve",
                    reservation: $reservation,
                    reason: 'Stock reserved during checkout.'
                );

                $this->assertInventory($variant);

                $reservations->push($reservation);
            }

            return $reservations;
        }, 3);
    }

    /*
    |--------------------------------------------------------------------------
    | Consume reserved stock
    |--------------------------------------------------------------------------
    |
    | Only call this from the trusted payment verification workflow,
    | inside the same database transaction that records verified payment.
    |
    */

    public function consumeOrder(Order $order): Collection
    {
        $this->requireTransaction();

        return DB::transaction(function () use ($order) {

            $lockedOrder = $this->lockOrder($order);

            if (!$lockedOrder->isPaid()) {
                $this->fail(
                    'Stock cannot be consumed without confirmed payment.'
                );
            }

            $items = $this->lockOrderItems($lockedOrder);

            $variants = $this->lockVariants(
                $items->pluck('product_variant_id')->all()
            );

            foreach ($variants as $variant) {
                $this->assertInventory($variant);
            }

            $reservations = $this->lockReservations(
                $lockedOrder
            );

            $this->assertReservationCoverage(
                $items,
                $reservations
            );

            if ($reservations->every(
                fn($reservation) => $reservation->isConsumed()
            )) {
                return $reservations;
            }

            if (!$reservations->every(
                fn($reservation) => $reservation->isActive()
            )) {
                $this->fail(
                    'Inventory requires reconciliation before fulfillment.'
                );
            }



            foreach ($reservations as $reservation) {

                $variant = $variants->get(
                    $reservation->product_variant_id
                );

                if (!$variant) {
                    throw new LogicException(
                        'Reserved product variant is missing.'
                    );
                }

                $quantity = $reservation->quantity;

                $this->assertInventory($variant);

                if (
                    $variant->stock < $quantity ||
                    $variant->reserved_stock < $quantity
                ) {
                    throw new LogicException(
                        'Inventory reservation balance is inconsistent.'
                    );
                }

                $this->applyMovement(
                    variant: $variant,
                    type: InventoryMovementType::Sale,
                    stockChange: -$quantity,
                    reservedChange: -$quantity,
                    idempotencyKey: "reservation:{$reservation->id}:consume",
                    reservation: $reservation,
                    reason: 'Stock deducted after confirmed payment.'
                );

                $reservation->status =
                    InventoryReservationStatus::Consumed;

                $reservation->consumed_at = now();

                $reservation->saveOrFail();

                $this->assertInventory($variant);
            }

            return $reservations;
        }, 3);
    }

    /*
    |--------------------------------------------------------------------------
    | Release stock for an order
    |--------------------------------------------------------------------------
    |
    | Only call after the payment reconciliation service establishes
    | that releasing the reservation is safe.
    |
    */

    public function releaseOrder(
        Order $order,
        string $reason,
        bool $expired = false
    ): Collection {

        $this->requireTransaction();

        if (trim($reason) === '') {
            $this->fail(
                'A reservation release reason is required.'
            );
        }

        return DB::transaction(function () use (
            $order,
            $reason,
            $expired
        ) {

            $lockedOrder = $this->lockOrder($order);

            if (
                $lockedOrder->paid_minor > 0 ||
                !in_array(
                    $lockedOrder->payment_status,
                    [
                        PaymentStatus::Unpaid,
                        PaymentStatus::Failed,
                    ],
                    true
                )
            ) {
                $this->fail(
                    'This order has a payment that requires reconciliation.'
                );
            }

            if (!in_array(
                $lockedOrder->status,
                [
                    OrderStatus::Expired,
                    OrderStatus::Cancelled,
                ],
                true
            )) {
                $this->fail(
                    'Only expired or cancelled orders can release stock.'
                );
            }

            if (
                $expired &&
                (
                    !$lockedOrder->expires_at ||
                    !$lockedOrder->expires_at->isPast()
                )
            ) {
                $this->fail(
                    'The order reservation has not expired.'
                );
            }

            $items = $this->lockOrderItems($lockedOrder);

            $variants = $this->lockVariants(
                $items->pluck('product_variant_id')->all()
            );

            foreach ($variants as $variant) {
                $this->assertInventory($variant);
            }

            $reservations = $this->lockReservations(
                $lockedOrder
            );

            $this->assertReservationCoverage(
                $items,
                $reservations
            );

            if ($reservations->every(
                fn($reservation) => in_array(
                    $reservation->status,
                    [
                        InventoryReservationStatus::Released,
                        InventoryReservationStatus::Expired,
                    ],
                    true
                )
            )) {
                return $reservations;
            }

            if (!$reservations->every(
                fn($reservation) => $reservation->isActive()
            )) {
                $this->fail(
                    'The order has inconsistent reservation states.'
                );
            }



            foreach ($reservations as $reservation) {

                $variant = $variants->get(
                    $reservation->product_variant_id
                );

                if (!$variant) {
                    throw new LogicException(
                        'Reserved product variant is missing.'
                    );
                }

                $this->assertInventory($variant);

                $quantity = $reservation->quantity;

                if ($variant->reserved_stock < $quantity) {
                    throw new LogicException(
                        'Reserved stock balance is inconsistent.'
                    );
                }

                $this->applyMovement(
                    variant: $variant,
                    type: $expired
                        ? InventoryMovementType::ReservationExpiry
                        : InventoryMovementType::ReservationRelease,
                    stockChange: 0,
                    reservedChange: -$quantity,
                    idempotencyKey: "reservation:{$reservation->id}:release",
                    reservation: $reservation,
                    reason: $reason
                );

                $reservation->status = $expired
                    ? InventoryReservationStatus::Expired
                    : InventoryReservationStatus::Released;

                $reservation->released_at = now();

                $reservation->release_reason = $reason;

                $reservation->saveOrFail();

                $this->assertInventory($variant);
            }

            return $reservations;
        }, 3);
    }

    /*
    |--------------------------------------------------------------------------
    | Administrative stock adjustments
    |--------------------------------------------------------------------------
    */

    public function adjustStock(
        ProductVariant $variant,
        int $quantityChange,
        InventoryMovementType $type,
        User $admin,
        string $reason,
        string $operationId
    ): InventoryMovement {

        $reason = trim($reason);

        if (
            $quantityChange === 0 ||
            abs($quantityChange) > 1000000 ||
            $reason === '' ||
            mb_strlen($reason) > 1000 ||
            !Str::isUuid($operationId)
        ) {
            $this->fail(
                'Invalid inventory adjustment information.'
            );
        }

        $increaseTypes = [
            InventoryMovementType::Restock,
            InventoryMovementType::AdjustmentIncrease,
        ];

        $decreaseTypes = [
            InventoryMovementType::AdjustmentDecrease,
            InventoryMovementType::Damage,
            InventoryMovementType::Loss,
        ];

        $allowedTypes = $quantityChange > 0
            ? $increaseTypes
            : $decreaseTypes;

        if (!in_array($type, $allowedTypes, true)) {
            $this->fail(
                'Invalid inventory adjustment type.'
            );
        }

        return DB::transaction(function () use (
            $variant,
            $quantityChange,
            $type,
            $admin,
            $reason,
            $operationId
        ) {

            $actor = User::query()
                ->whereKey($admin->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (
                $actor->role !== 'admin' ||
                !$actor->isActive() ||
                !$actor->hasVerifiedEmail()
            ) {
                throw new AuthorizationException(
                    'You cannot adjust inventory.'
                );
            }

            $lockedVariant = ProductVariant::query()
                ->whereKey($variant->id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->assertInventory($lockedVariant);

            $key = 'admin-adjustment:' . $operationId;

          $existing = InventoryMovement::query()
    ->where('idempotency_key', $key)
    ->lockForUpdate()
    ->first();

            if ($existing) {

                if (
                    (int) $existing->product_variant_id
                    !== (int) $lockedVariant->id ||
                    $existing->stock_change !== $quantityChange ||
                    $existing->type !== $type ||
                    (int) $existing->performed_by
                    !== (int) $actor->id ||
                    $existing->reason !== $reason
                ) {
                    $this->fail(
                        'This operation identifier has already been used.'
                    );
                }

                return $existing;
            }

            $newStock = $lockedVariant->stock
                + $quantityChange;

            if ($newStock < $lockedVariant->reserved_stock) {
                $this->fail(
                    'Stock cannot be reduced below reserved quantities.'
                );
            }

            $this->ensureOpeningBalance($lockedVariant);

            return $this->applyMovement(
                variant: $lockedVariant,
                type: $type,
                stockChange: $quantityChange,
                reservedChange: 0,
                idempotencyKey: $key,
                actor: $actor,
                reason: $reason
            );
        }, 3);
    }

    /*
    |--------------------------------------------------------------------------
    | Record existing inventory opening balance
    |--------------------------------------------------------------------------
    */

    public function recordOpeningBalance(
        ProductVariant $variant
    ): InventoryMovement {

        return DB::transaction(function () use ($variant) {

            $lockedVariant = ProductVariant::query()
                ->whereKey($variant->id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->assertInventory($lockedVariant);

            return $this->ensureOpeningBalance(
                $lockedVariant
            );
        }, 3);
    }

    private function ensureOpeningBalance(
        ProductVariant $variant
    ): InventoryMovement {

        $this->requireTransaction();

        $key = "variant:{$variant->id}:opening-balance";
$existing = InventoryMovement::query()
    ->where('idempotency_key', $key)
    ->lockForUpdate()
    ->first();

        if ($existing) {
            return $existing;
        }

        if (
            $variant->reserved_stock !== 0 ||
            $variant->inventoryMovements()->exists()
        ) {
            throw new LogicException(
                'Cannot establish an opening balance for inconsistent inventory.'
            );
        }

        return $this->recordMovement(
            variant: $variant,
            type: InventoryMovementType::OpeningBalance,
            stockChange: $variant->stock,
            reservedChange: 0,
            stockBefore: 0,
            stockAfter: $variant->stock,
            reservedBefore: 0,
            reservedAfter: 0,
            idempotencyKey: $key,
            reason: 'Initial inventory balance.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Apply an inventory movement
    |--------------------------------------------------------------------------
    */

    private function applyMovement(
        ProductVariant $variant,
        InventoryMovementType $type,
        int $stockChange,
        int $reservedChange,
        string $idempotencyKey,
        ?InventoryReservation $reservation = null,
        ?User $actor = null,
        ?string $reason = null
    ): InventoryMovement {

        $this->requireTransaction();

        if (
            $variant->stock < 0 ||
            $variant->reserved_stock < 0 ||
            $variant->reserved_stock > $variant->stock
        ) {
            throw new LogicException(
                'Invalid inventory balance before movement.'
            );
        }

        $stockBefore = (int) $variant->stock;

        $reservedBefore = (int) $variant->reserved_stock;

        $stockAfter = $stockBefore + $stockChange;

        $reservedAfter = $reservedBefore + $reservedChange;

        if (
            $stockAfter < 0 ||
            $reservedAfter < 0 ||
            $reservedAfter > $stockAfter ||
            $stockAfter > 4294967295
        ) {
            throw new LogicException(
                'The inventory movement violates stock constraints.'
            );
        }

        $variant->stock = $stockAfter;

        $variant->reserved_stock = $reservedAfter;

        $variant->saveOrFail();

        return $this->recordMovement(
            variant: $variant,
            type: $type,
            stockChange: $stockChange,
            reservedChange: $reservedChange,
            stockBefore: $stockBefore,
            stockAfter: $stockAfter,
            reservedBefore: $reservedBefore,
            reservedAfter: $reservedAfter,
            idempotencyKey: $idempotencyKey,
            reservation: $reservation,
            actor: $actor,
            reason: $reason
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Permanent inventory movement history
    |--------------------------------------------------------------------------
    */

    private function recordMovement(
        ProductVariant $variant,
        InventoryMovementType $type,
        int $stockChange,
        int $reservedChange,
        int $stockBefore,
        int $stockAfter,
        int $reservedBefore,
        int $reservedAfter,
        string $idempotencyKey,
        ?InventoryReservation $reservation = null,
        ?User $actor = null,
        ?string $reason = null
    ): InventoryMovement {

        $this->requireTransaction();

        $item = $reservation?->orderItem;

        $product = $variant->product()
            ->withTrashed()
            ->first();

        $movement = new InventoryMovement();

        $movement->public_id = (string) Str::uuid();

        $movement->idempotency_key = $idempotencyKey;

        $movement->product_variant_id = $variant->id;

        $movement->order_id = $reservation?->order_id;

        $movement->order_item_id =
            $reservation?->order_item_id;

        $movement->inventory_reservation_id =
            $reservation?->id;

        $movement->product_name =
            $item?->product_name
            ?? $product?->name
            ?? 'Unavailable product';

        $movement->variant_sku =
            $item?->variant_sku ?? $variant->sku;

        $movement->color =
            $item?->color ?? $variant->color;

        $movement->size =
            $item?->size ?? $variant->size;

        $movement->type = $type;

        $movement->stock_change = $stockChange;

        $movement->reserved_change = $reservedChange;

        $movement->stock_before = $stockBefore;

        $movement->stock_after = $stockAfter;

        $movement->reserved_before = $reservedBefore;

        $movement->reserved_after = $reservedAfter;

        $movement->performed_by = $actor?->id;

        $movement->actor_type = $actor
            ? 'admin'
            : 'system';

        $movement->actor_name = $actor?->name;

        $movement->reason = $reason;

        $movement->created_at = now();

        $movement->saveOrFail();

        return $movement;
    }

    /*
    |--------------------------------------------------------------------------
    | Database locking helpers
    |--------------------------------------------------------------------------
    */

    private function lockOrder(Order $order): Order
    {
        return Order::query()
            ->whereKey($order->id)
            ->lockForUpdate()
            ->firstOrFail();
    }

    private function lockOrderItems(
        Order $order
    ): Collection {

        return OrderItem::query()
            ->where('order_id', $order->id)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();
    }

    private function lockReservations(
        Order $order
    ): Collection {

        return InventoryReservation::query()
            ->where('order_id', $order->id)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();
    }

   private function lockVariants(
    array $variantIds
): Collection {

    $this->requireTransaction();

    if (
        empty($variantIds) ||
        in_array(null, $variantIds, true)
    ) {
        $this->fail(
            'An order product variant is missing.'
        );
    }

    $variantIds = array_values(
        array_unique(
            array_map('intval', $variantIds)
        )
    );

    sort($variantIds, SORT_NUMERIC);

    $variants = collect();

    foreach ($variantIds as $variantId) {

        $variant = ProductVariant::query()
            ->whereKey($variantId)
            ->lockForUpdate()
            ->first();

        if (!$variant) {

            $this->fail(
                'A product variant is no longer available.'
            );

        }

        $variants->put(
            $variant->id,
            $variant
        );

    }

    return $variants;
}

    /*
    |--------------------------------------------------------------------------
    | Inventory consistency checks
    |--------------------------------------------------------------------------
    */

    private function assertInventory(
        ProductVariant $variant
    ): void {

        if (
            $variant->stock < 0 ||
            $variant->reserved_stock < 0 ||
            $variant->reserved_stock > $variant->stock
        ) {

            throw new LogicException(
                "Invalid inventory balance for variant {$variant->id}."
            );
        }

        /*
    |--------------------------------------------------------------------------
    | Read Current Reservation Records
    |--------------------------------------------------------------------------
    |
    | The product variant must already be locked before
    | this method is called.
    |
    */

        $activeReservations = InventoryReservation::query()
            ->where('product_variant_id', $variant->id)
            ->active()
            ->orderBy('id')
            ->lockForUpdate()
            ->get([
                'id',
                'quantity',
            ]);

        $activeQuantity = (int) $activeReservations
            ->sum('quantity');

        if (
            $activeQuantity !==
            (int) $variant->reserved_stock
        ) {

            throw new LogicException(
                "Reservation balance mismatch for variant {$variant->id}."
            );
        }
    }

    private function assertReservationCoverage(
        Collection $items,
        Collection $reservations
    ): void {

        if (
            $items->isEmpty() ||
            $items->count() !== $reservations->count()
        ) {
            throw new LogicException(
                'Order reservation coverage is incomplete.'
            );
        }

        $byItem = $reservations->keyBy('order_item_id');

        foreach ($items as $item) {

            $reservation = $byItem->get($item->id);

            if (
                !$reservation ||
                (int) $reservation->quantity !== (int) $item->quantity ||
                (int) $reservation->product_variant_id
                !== (int) $item->product_variant_id
            ) {
                throw new LogicException(
                    'Order item reservation does not match.'
                );
            }
        }
    }

    private function requireTransaction(): void
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException(
                'This inventory operation requires a database transaction.'
            );
        }
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages([
            'inventory' => $message,
        ]);
    }
}
