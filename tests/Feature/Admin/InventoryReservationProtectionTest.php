<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Models\Address;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Order;
use App\Models\ProductVariant;
use App\Models\InventoryMovement;
use App\Services\OrderService;
use Database\Seeders\ProductSeeder;
use Database\Seeders\ShippingSeeder;
use Database\Seeders\StoreSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class InventoryReservationProtectionTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $customer;

    private Address $address;

    private ProductVariant $variant;

    private Order $order;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([
            StoreSettingsSeeder::class,
            ShippingSeeder::class,
            ProductSeeder::class,
        ]);

        config([
            'checkout.reservation_minutes' => 30,
            'checkout.currency' => 'NGN',
        ]);

        /*
        |--------------------------------------------------------------------------
        | Create Authorized Administrator
        |--------------------------------------------------------------------------
        */

        $this->admin = User::factory()->create([
            'role' => 'admin',
            'admin_role' => 'staff',
            'admin_permissions' => [
                'dashboard.view',
                'inventory.manage',
            ],
            'is_active' => true,
            'email_verified_at' => now(),
            'security_version' => 1,
        ]);

        /*
        |--------------------------------------------------------------------------
        | Create Customer
        |--------------------------------------------------------------------------
        */

        $this->customer = User::factory()->create([
            'name' => 'VTB Test Customer',
            'role' => 'customer',
            'is_active' => true,
            'email_verified_at' => now(),
            'security_version' => 1,
        ]);

        /*
        |--------------------------------------------------------------------------
        | Create Customer Delivery Address
        |--------------------------------------------------------------------------
        */

        $this->address = new Address();

        $this->address->forceFill([
            'user_id' => $this->customer->id,
            'label' => 'Home',
            'recipient_name' => 'VTB Test Customer',
            'phone' => '+2348000000000',
            'country_code' => 'NG',
            'state' => 'Lagos',
            'city' => 'Ikeja',
            'address_line_1' => '10 Test Street',
            'is_default' => true,
        ])->saveOrFail();

        /*
        |--------------------------------------------------------------------------
        | Select Product Variant
        |--------------------------------------------------------------------------
        */

        $this->variant = ProductVariant::query()
            ->where('sku', 'VTB-TEE-PNK-S')
            ->firstOrFail();

        /*
        |--------------------------------------------------------------------------
        | Create Customer Cart
        |--------------------------------------------------------------------------
        */

        $cart = new Cart();

        $cart->forceFill([
            'user_id' => $this->customer->id,
        ])->saveOrFail();

        $cartItem = new CartItem();

        $cartItem->forceFill([
            'cart_id' => $cart->id,
            'product_variant_id' => $this->variant->id,
            'quantity' => 2,
        ])->saveOrFail();

        /*
        |--------------------------------------------------------------------------
        | Create Genuine Checkout Reservation
        |--------------------------------------------------------------------------
        */

        $orderService = app(OrderService::class);

        $preview = $orderService->preview(
            $this->customer,
            $this->address->id
        );

        $this->order = $orderService->createOrder(
            $this->customer,
            $this->address->id,
            $preview['checkout_token'],
            $preview['checkout_fingerprint']
        );

        $this->variant->refresh();

        /*
        |--------------------------------------------------------------------------
        | Verify Initial Inventory State
        |--------------------------------------------------------------------------
        */

        $this->assertSame(
            10,
            (int) $this->variant->stock
        );

        $this->assertSame(
            2,
            (int) $this->variant->reserved_stock
        );

        $this->assertSame(
            8,
            (int) $this->variant->available_stock
        );

        /*
        |--------------------------------------------------------------------------
        | Authenticate Administrator
        |--------------------------------------------------------------------------
        */

        $this->actingAs($this->admin, 'web')
            ->withSession([
                'security_version' => $this->admin->security_version,
                'security_user_id' => $this->admin->id,
            ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Test Helpers
    |--------------------------------------------------------------------------
    */

    private function adjustmentUrl(): string
    {
        return route(
            'admin.inventory.adjust',
            $this->variant
        );
    }

    private function payload(
        string $type,
        int $quantity,
        ?string $operationId = null
    ): array {

        return [
            'type' => $type,
            'quantity' => $quantity,
            'reason' => 'Automated reservation protection test',
            'operation_id' => $operationId
                ?? (string) Str::uuid(),
        ];
    }

    private function assertStock(
        int $physical,
        int $reserved,
        int $available
    ): void {

        $variant = $this->variant->fresh();

        $this->assertSame(
            $physical,
            (int) $variant->stock
        );

        $this->assertSame(
            $reserved,
            (int) $variant->reserved_stock
        );

        $this->assertSame(
            $available,
            (int) $variant->available_stock
        );
    }

    private function movementCount(): int
    {
        return InventoryMovement::query()
            ->where(
                'product_variant_id',
                $this->variant->id
            )
            ->count();
    }

    private function assertReservationIntact(): void
    {
        $this->assertDatabaseHas(
            'inventory_reservations',
            [
                'order_id' => $this->order->id,
                'product_variant_id' => $this->variant->id,
                'quantity' => 2,
                'status' => 'active',
            ]
        );
    }

    private function performAdjustment(
        string $type,
        int $quantity
    ): void {

        $this->post(
            $this->adjustmentUrl(),
            $this->payload($type, $quantity)
        )->assertRedirect(
            route(
                'admin.inventory.show',
                $this->variant
            )
        )->assertSessionHas('success');
    }

    private function assertAdjustmentRejected(
        string $type,
        int $quantity
    ): void {

        $before = $this->movementCount();

        $variant = $this->variant->fresh();

        $physical = (int) $variant->stock;

        $reserved = (int) $variant->reserved_stock;

        $available = (int) $variant->available_stock;

        $this->postJson(
            $this->adjustmentUrl(),
            $this->payload($type, $quantity)
        )->assertUnprocessable();

        $this->assertStock(
            $physical,
            $reserved,
            $available
        );

        $this->assertSame(
            $before,
            $this->movementCount()
        );

        $this->assertReservationIntact();
    }

    /*
    |--------------------------------------------------------------------------
    | Test 1: Genuine Checkout Reservation
    |--------------------------------------------------------------------------
    */

    public function test_checkout_creates_genuine_inventory_reservation(): void
    {
        $this->assertStock(10, 2, 8);

        $this->assertReservationIntact();

        $this->assertDatabaseHas(
            'inventory_movements',
            [
                'product_variant_id' => $this->variant->id,
                'order_id' => $this->order->id,
                'type' => 'reservation',
                'stock_change' => 0,
                'reserved_change' => 2,
                'stock_before' => 10,
                'stock_after' => 10,
                'reserved_before' => 0,
                'reserved_after' => 2,
            ]
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 2: Reserved Stock Cannot Be Removed
    |--------------------------------------------------------------------------
    */

    public function test_admin_cannot_remove_reserved_stock(): void
    {
        $this->assertAdjustmentRejected(
            'adjustment_decrease',
            9
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 3: Damaged Stock Protection
    |--------------------------------------------------------------------------
    */

    public function test_damage_adjustment_cannot_remove_reserved_stock(): void
    {
        $this->assertAdjustmentRejected(
            'damage',
            9
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 4: Missing Stock Protection
    |--------------------------------------------------------------------------
    */

    public function test_loss_adjustment_cannot_remove_reserved_stock(): void
    {
        $this->assertAdjustmentRejected(
            'loss',
            9
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 5: Available Stock Can Be Removed
    |--------------------------------------------------------------------------
    */

    public function test_admin_can_remove_unreserved_stock(): void
    {
        $before = $this->movementCount();

        $this->performAdjustment(
            'adjustment_decrease',
            3
        );

        $this->assertStock(7, 2, 5);

        $this->assertReservationIntact();

        $this->assertSame(
            $before + 1,
            $this->movementCount()
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 6: Remove All Available Stock
    |--------------------------------------------------------------------------
    */

    public function test_admin_can_remove_exactly_all_available_stock(): void
    {
        $this->performAdjustment(
            'adjustment_decrease',
            8
        );

        $this->assertStock(2, 2, 0);

        $this->assertReservationIntact();

        $this->assertSame(
            'fully_reserved',
            $this->variant->fresh()->inventory_status
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 7: Fully Reserved Stock Cannot Be Removed
    |--------------------------------------------------------------------------
    */

    public function test_fully_reserved_inventory_cannot_be_reduced(): void
    {
        $this->performAdjustment(
            'adjustment_decrease',
            8
        );

        $this->assertStock(2, 2, 0);

        $this->assertAdjustmentRejected(
            'adjustment_decrease',
            1
        );

        $this->assertAdjustmentRejected(
            'damage',
            1
        );

        $this->assertAdjustmentRejected(
            'loss',
            1
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 8: Restocking Preserves Reservations
    |--------------------------------------------------------------------------
    */

    public function test_restocking_does_not_change_reserved_quantities(): void
    {
        $this->performAdjustment(
            'restock',
            20
        );

        $this->assertStock(30, 2, 28);

        $this->assertReservationIntact();
    }

    /*
    |--------------------------------------------------------------------------
    | Test 9: Manual Increase Preserves Reservations
    |--------------------------------------------------------------------------
    */

    public function test_manual_stock_increase_preserves_reservations(): void
    {
        $this->performAdjustment(
            'adjustment_increase',
            5
        );

        $this->assertStock(15, 2, 13);

        $this->assertReservationIntact();
    }

    /*
    |--------------------------------------------------------------------------
    | Test 10: Restocking Fully Reserved Inventory
    |--------------------------------------------------------------------------
    */

    public function test_restocking_fully_reserved_inventory_restores_availability(): void
    {
        $this->performAdjustment(
            'adjustment_decrease',
            8
        );

        $this->assertStock(2, 2, 0);

        $this->performAdjustment(
            'restock',
            10
        );

        $this->assertStock(12, 2, 10);

        $this->assertSame(
            'in_stock',
            $this->variant->fresh()->inventory_status
        );

        $this->assertReservationIntact();
    }

    /*
    |--------------------------------------------------------------------------
    | Test 11: Reserved Inventory Audit Trail
    |--------------------------------------------------------------------------
    */

    public function test_adjustment_records_correct_reserved_stock_balances(): void
    {
        $this->performAdjustment(
            'adjustment_decrease',
            3
        );

        $this->assertDatabaseHas(
            'inventory_movements',
            [
                'product_variant_id' => $this->variant->id,
                'type' => 'adjustment_decrease',
                'stock_change' => -3,
                'stock_before' => 10,
                'stock_after' => 7,
                'reserved_change' => 0,
                'reserved_before' => 2,
                'reserved_after' => 2,
                'performed_by' => $this->admin->id,
            ]
        );

        $movement = InventoryMovement::query()
            ->where(
                'product_variant_id',
                $this->variant->id
            )
            ->latest('id')
            ->firstOrFail();

        $this->assertSame(
            8,
            (int) $movement->available_before
        );

        $this->assertSame(
            5,
            (int) $movement->available_after
        );

        $this->assertReservationIntact();
    }

    /*
    |--------------------------------------------------------------------------
    | Test 12: Duplicate Adjustment With Reserved Stock
    |--------------------------------------------------------------------------
    */

    public function test_duplicate_adjustment_does_not_remove_stock_twice(): void
    {
        $before = $this->movementCount();

        $payload = $this->payload(
            'adjustment_decrease',
            5
        );

        $this->post(
            $this->adjustmentUrl(),
            $payload
        )->assertRedirect(
            route(
                'admin.inventory.show',
                $this->variant
            )
        )->assertSessionHas('success');

        $this->post(
            $this->adjustmentUrl(),
            $payload
        )->assertRedirect(
            route(
                'admin.inventory.show',
                $this->variant
            )
        )->assertSessionHas('success');

        $this->assertStock(5, 2, 3);

        $this->assertSame(
            $before + 1,
            $this->movementCount()
        );

        $this->assertReservationIntact();
    }

    /*
    |--------------------------------------------------------------------------
    | Test 13: Low Stock Status Uses Available Stock
    |--------------------------------------------------------------------------
    */

    public function test_low_stock_status_is_based_on_available_inventory(): void
    {
        $this->performAdjustment(
            'adjustment_decrease',
            3
        );

        $this->assertStock(7, 2, 5);

        $this->assertSame(
            'low_stock',
            $this->variant->fresh()->inventory_status
        );

        $this->assertReservationIntact();
    }

    /*
    |--------------------------------------------------------------------------
    | Test 14: Multiple Sequential Stock Adjustments
    |--------------------------------------------------------------------------
    */

    public function test_multiple_adjustments_preserve_customer_reservation(): void
    {
        $before = $this->movementCount();

        $this->performAdjustment(
            'restock',
            10
        );

        $this->assertStock(20, 2, 18);

        $this->performAdjustment(
            'damage',
            4
        );

        $this->assertStock(16, 2, 14);

        $this->performAdjustment(
            'loss',
            3
        );

        $this->assertStock(13, 2, 11);

        $this->performAdjustment(
            'adjustment_decrease',
            5
        );

        $this->assertStock(8, 2, 6);

        $this->assertSame(
            $before + 4,
            $this->movementCount()
        );

        $this->assertReservationIntact();
    }
}