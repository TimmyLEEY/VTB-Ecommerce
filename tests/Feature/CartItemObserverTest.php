<?php

namespace Tests\Feature;

use App\Models\Cart;
use App\Models\CartItem;
use App\Models\ProductVariant;
use App\Models\User;
use Database\Seeders\ProductSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Tests\TestCase;

class CartItemObserverTest extends TestCase
{
    use DatabaseMigrations;

    private Cart $cart;

    private ProductVariant $variant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(ProductSeeder::class);

        $customer = User::factory()->create();

        $this->cart = new Cart();

        $this->cart->forceFill([
            'user_id' => $customer->id,
        ])->saveOrFail();

        $this->variant = ProductVariant::query()
            ->firstOrFail();
    }

    private function createCartItem(
        int $quantity = 5
    ): CartItem {

        $item = new CartItem();

        $item->forceFill([

            'cart_id' => $this->cart->id,

            'product_variant_id' => $this->variant->id,

            'quantity' => $quantity,

        ])->saveOrFail();

        return $item->refresh();
    }

    public function test_new_cart_item_has_zero_removal_history(): void
    {
        $item = $this->createCartItem();

        $this->assertSame(
            0,
            (int) $item->removed_quantity_total
        );
    }

    public function test_quantity_reduction_updates_removal_counter(): void
    {
        $item = $this->createCartItem(5);

        $item->forceFill([
            'quantity' => 3,
        ])->saveOrFail();

        $item->refresh();

        $this->assertSame(
            3,
            (int) $item->quantity
        );

        $this->assertSame(
            2,
            (int) $item->removed_quantity_total
        );
    }

    public function test_quantity_increase_does_not_update_removal_counter(): void
    {
        $item = $this->createCartItem(5);

        $item->forceFill([
            'quantity' => 8,
        ])->saveOrFail();

        $item->refresh();

        $this->assertSame(
            8,
            (int) $item->quantity
        );

        $this->assertSame(
            0,
            (int) $item->removed_quantity_total
        );
    }

    public function test_readding_quantity_preserves_removal_history(): void
    {
        $item = $this->createCartItem(5);

        $item->forceFill([
            'quantity' => 2,
        ])->saveOrFail();

        $item->refresh();

        $item->forceFill([
            'quantity' => 5,
        ])->saveOrFail();

        $item->refresh();

        $this->assertSame(
            5,
            (int) $item->quantity
        );

        $this->assertSame(
            3,
            (int) $item->removed_quantity_total
        );
    }

    public function test_multiple_reductions_accumulate(): void
    {
        $item = $this->createCartItem(5);

        foreach ([3, 7, 6, 9, 4] as $quantity) {

            $item->forceFill([
                'quantity' => $quantity,
            ])->saveOrFail();

            $item->refresh();
        }

        $this->assertSame(
            4,
            (int) $item->quantity
        );

        $this->assertSame(
            8,
            (int) $item->removed_quantity_total
        );
    }

    public function test_unchanged_quantity_does_not_increment_counter(): void
    {
        $item = $this->createCartItem(5);

        $item->forceFill([
            'quantity' => 3,
        ])->saveOrFail();

        $item->refresh();

        $item->forceFill([
            'quantity' => 3,
        ])->saveOrFail();

        $item->refresh();

        $this->assertSame(
            2,
            (int) $item->removed_quantity_total
        );
    }

    public function test_recreated_cart_item_has_independent_history(): void
    {
        $original = $this->createCartItem(5);

        $original->forceFill([
            'quantity' => 2,
        ])->saveOrFail();

        $original->refresh();

        $originalId = $original->id;

        $this->assertSame(
            3,
            (int) $original->removed_quantity_total
        );

        $original->delete();

        $replacement = $this->createCartItem(4);

        $this->assertNotEquals(
            $originalId,
            $replacement->id
        );

        $this->assertSame(
            4,
            (int) $replacement->quantity
        );

        $this->assertSame(
            0,
            (int) $replacement->removed_quantity_total
        );
    }

    public function test_invalid_quantity_is_rejected(): void
    {
        $item = $this->createCartItem(5);

        $this->expectException(
            \LogicException::class
        );

        $item->forceFill([
            'quantity' => 0,
        ])->saveOrFail();
    }
}