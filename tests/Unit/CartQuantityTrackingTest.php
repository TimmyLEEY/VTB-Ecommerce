<?php

namespace Tests\Unit;

use App\Models\CartItem;
use App\Services\CartQuantityTrackingService;
use LogicException;
use PHPUnit\Framework\TestCase;

class CartQuantityTrackingTest extends TestCase
{
    private CartQuantityTrackingService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = new CartQuantityTrackingService();
    }

    private function cartItem(
        int $quantity,
        int $removedTotal = 0
    ): CartItem {

        $item = new CartItem();

        $item->forceFill([
            'quantity' => $quantity,
            'removed_quantity_total' => $removedTotal,
        ]);

        return $item;
    }

    private function snapshot(
        int $quantity,
        int $removedTotal = 0
    ): array {

        return [
            'cart_item_id' => 1,
            'product_variant_id' => 1,
            'quantity' => $quantity,
            'removed_quantity_total' => $removedTotal,
        ];
    }

    public function test_purchased_quantity_is_removed(): void
    {
        $remaining = $this->service->remainingQuantity(
            $this->cartItem(5),
            $this->snapshot(5),
            2
        );

        $this->assertSame(0, $remaining);
    }

    public function test_additional_quantity_is_preserved(): void
    {
        $remaining = $this->service->remainingQuantity(
            $this->cartItem(8),
            $this->snapshot(5),
            2
        );

        $this->assertSame(3, $remaining);
    }

    public function test_previously_removed_quantity_is_not_deducted_twice(): void
    {
        $remaining = $this->service->remainingQuantity(
            $this->cartItem(3, 2),
            $this->snapshot(5),
            2
        );

        $this->assertSame(0, $remaining);
    }

    public function test_removed_and_readded_quantities_are_preserved(): void
    {
        $remaining = $this->service->remainingQuantity(
            $this->cartItem(6, 3),
            $this->snapshot(5),
            2
        );

        $this->assertSame(4, $remaining);
    }

    public function test_existing_removal_history_is_respected(): void
    {
        $remaining = $this->service->remainingQuantity(
            $this->cartItem(6, 13),
            $this->snapshot(5, 10),
            2
        );

        $this->assertSame(4, $remaining);
    }

    public function test_removals_beyond_purchased_quantity_preserve_current_items(): void
    {
        $remaining = $this->service->remainingQuantity(
            $this->cartItem(4, 7),
            $this->snapshot(5),
            2
        );

        $this->assertSame(4, $remaining);
    }

    public function test_multiple_quantity_changes_are_supported(): void
    {
        /*
         * Purchased: 5
         * Removed: 2
         * Added: 4
         * Removed: 1
         * Added: 3
         *
         * Current quantity: 9
         * Cumulative removals: 3
         * Remaining purchased quantity: 2
         * Preserved quantity: 7
         */

        $remaining = $this->service->remainingQuantity(
            $this->cartItem(9, 3),
            $this->snapshot(5),
            2
        );

        $this->assertSame(7, $remaining);
    }

    public function test_legacy_snapshot_preserves_current_quantity(): void
    {
        $remaining = $this->service->remainingQuantity(
            $this->cartItem(5),
            [
                'quantity' => 5,
            ],
            1
        );

        $this->assertSame(5, $remaining);
    }

    public function test_unsupported_snapshot_version_is_rejected(): void
    {
        $this->expectException(LogicException::class);

        $this->service->remainingQuantity(
            $this->cartItem(5),
            $this->snapshot(5),
            3
        );
    }

    public function test_missing_snapshot_counter_is_rejected(): void
    {
        $this->expectException(LogicException::class);

        $this->service->remainingQuantity(
            $this->cartItem(5),
            [
                'quantity' => 5,
            ],
            2
        );
    }

    public function test_decreasing_removal_counter_is_rejected(): void
    {
        $this->expectException(LogicException::class);

        $this->service->remainingQuantity(
            $this->cartItem(5, 2),
            $this->snapshot(5, 10),
            2
        );
    }

    public function test_invalid_purchased_quantity_is_rejected(): void
    {
        $this->expectException(LogicException::class);

        $this->service->remainingQuantity(
            $this->cartItem(5),
            $this->snapshot(0),
            2
        );
    }

    public function test_invalid_current_quantity_is_rejected(): void
    {
        $this->expectException(LogicException::class);

        $this->service->remainingQuantity(
            $this->cartItem(0),
            $this->snapshot(5),
            2
        );
    }

    public function test_negative_removal_counter_is_rejected(): void
    {
        $this->expectException(LogicException::class);

        $this->service->remainingQuantity(
            $this->cartItem(5, -1),
            $this->snapshot(5),
            2
        );
    }
}