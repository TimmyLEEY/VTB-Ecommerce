<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use App\Models\ProductVariant;
use App\Models\InventoryMovement;
use App\Services\InventoryService;
use Database\Seeders\ProductSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use LogicException;
use Tests\TestCase;

class InventoryAdjustmentTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private ProductVariant $variant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(ProductSeeder::class);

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

        $this->variant = ProductVariant::query()
            ->where('sku', 'VTB-TEE-PNK-S')
            ->firstOrFail();

        app(InventoryService::class)
            ->recordOpeningBalance($this->variant);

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
        string $type = 'restock',
        int $quantity = 5,
        ?string $operationId = null
    ): array {

        return [
            'type' => $type,
            'quantity' => $quantity,
            'reason' => 'Automated inventory adjustment test',
            'operation_id' => $operationId
                ?? (string) Str::uuid(),
        ];
    }

    private function assertStock(
        int $physical,
        int $reserved = 0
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
            $physical - $reserved,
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

    private function latestMovement(): InventoryMovement
    {
        return InventoryMovement::query()
            ->where(
                'product_variant_id',
                $this->variant->id
            )
            ->latest('id')
            ->firstOrFail();
    }

    private function performAdjustment(
        string $type,
        int $quantity,
        int $expectedStock
    ): void {

        $before = (int) $this->variant->fresh()->stock;

        $movementsBefore = $this->movementCount();

        $payload = $this->payload(
            $type,
            $quantity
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

        $this->assertStock($expectedStock);

        $this->assertSame(
            $movementsBefore + 1,
            $this->movementCount()
        );

        $this->assertDatabaseHas(
            'inventory_movements',
            [
                'product_variant_id' => $this->variant->id,
                'type' => $type,
                'stock_before' => $before,
                'stock_after' => $expectedStock,
                'stock_change' => $expectedStock - $before,
                'reserved_change' => 0,
                'performed_by' => $this->admin->id,
                'reason' => $payload['reason'],
            ]
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 1: Opening Inventory Balance
    |--------------------------------------------------------------------------
    */

    public function test_opening_inventory_balance_is_recorded(): void
    {
        $this->assertStock(10);

        $this->assertDatabaseHas(
            'inventory_movements',
            [
                'product_variant_id' => $this->variant->id,
                'type' => 'opening_balance',
                'stock_before' => 0,
                'stock_after' => 10,
                'stock_change' => 10,
            ]
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 2: Opening Balance Idempotency
    |--------------------------------------------------------------------------
    */

    public function test_opening_balance_cannot_be_recorded_twice(): void
    {
        $before = $this->movementCount();

        $service = app(InventoryService::class);

        $first = $service->recordOpeningBalance(
            $this->variant
        );

        $second = $service->recordOpeningBalance(
            $this->variant
        );

        $this->assertSame(
            $first->id,
            $second->id
        );

        $this->assertSame(
            $before,
            $this->movementCount()
        );

        $this->assertStock(10);
    }

    /*
    |--------------------------------------------------------------------------
    | Test 3: Restocking
    |--------------------------------------------------------------------------
    */

    public function test_admin_can_restock_inventory(): void
    {
        $this->performAdjustment(
            'restock',
            20,
            30
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 4: Manual Stock Increase
    |--------------------------------------------------------------------------
    */

    public function test_admin_can_increase_inventory(): void
    {
        $this->performAdjustment(
            'adjustment_increase',
            5,
            15
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 5: Manual Stock Decrease
    |--------------------------------------------------------------------------
    */

    public function test_admin_can_decrease_inventory(): void
    {
        $this->performAdjustment(
            'adjustment_decrease',
            3,
            7
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 6: Damaged Stock
    |--------------------------------------------------------------------------
    */

    public function test_admin_can_remove_damaged_inventory(): void
    {
        $this->performAdjustment(
            'damage',
            4,
            6
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 7: Missing Stock
    |--------------------------------------------------------------------------
    */

    public function test_admin_can_remove_missing_inventory(): void
    {
        $this->performAdjustment(
            'loss',
            2,
            8
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 8: Insufficient Stock
    |--------------------------------------------------------------------------
    */

    public function test_stock_cannot_be_reduced_below_zero(): void
    {
        $before = $this->movementCount();

        $this->postJson(
            $this->adjustmentUrl(),
            $this->payload(
                'adjustment_decrease',
                11
            )
        )->assertUnprocessable();

        $this->assertStock(10);

        $this->assertSame(
            $before,
            $this->movementCount()
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 9: Reduce Stock To Zero
    |--------------------------------------------------------------------------
    */

    public function test_stock_can_be_reduced_to_exactly_zero(): void
    {
        $this->performAdjustment(
            'adjustment_decrease',
            10,
            0
        );

        $this->assertSame(
            'out_of_stock',
            $this->variant->fresh()->inventory_status
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 10: Zero Quantity
    |--------------------------------------------------------------------------
    */

    public function test_zero_adjustment_quantity_is_rejected(): void
    {
        $before = $this->movementCount();

        $this->postJson(
            $this->adjustmentUrl(),
            $this->payload('restock', 0)
        )->assertUnprocessable()
            ->assertJsonValidationErrors('quantity');

        $this->assertStock(10);

        $this->assertSame(
            $before,
            $this->movementCount()
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 11: Negative Quantity
    |--------------------------------------------------------------------------
    */

    public function test_negative_adjustment_quantity_is_rejected(): void
    {
        $before = $this->movementCount();

        $this->postJson(
            $this->adjustmentUrl(),
            $this->payload('restock', -5)
        )->assertUnprocessable()
            ->assertJsonValidationErrors('quantity');

        $this->assertStock(10);

        $this->assertSame(
            $before,
            $this->movementCount()
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 12: Excessive Adjustment Quantity
    |--------------------------------------------------------------------------
    */

    public function test_excessive_adjustment_quantity_is_rejected(): void
    {
        $before = $this->movementCount();

        $this->postJson(
            $this->adjustmentUrl(),
            $this->payload('restock', 1000001)
        )->assertUnprocessable()
            ->assertJsonValidationErrors('quantity');

        $this->assertStock(10);

        $this->assertSame(
            $before,
            $this->movementCount()
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 13: Missing Adjustment Reason
    |--------------------------------------------------------------------------
    */

    public function test_adjustment_requires_a_reason(): void
    {
        $before = $this->movementCount();

        $payload = $this->payload();

        unset($payload['reason']);

        $this->postJson(
            $this->adjustmentUrl(),
            $payload
        )->assertUnprocessable()
            ->assertJsonValidationErrors('reason');

        $this->assertStock(10);

        $this->assertSame(
            $before,
            $this->movementCount()
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 14: Whitespace Reason
    |--------------------------------------------------------------------------
    */

    public function test_whitespace_adjustment_reason_is_rejected(): void
    {
        $before = $this->movementCount();

        $payload = $this->payload();

        $payload['reason'] = '     ';

        $this->postJson(
            $this->adjustmentUrl(),
            $payload
        )->assertUnprocessable()
            ->assertJsonValidationErrors('reason');

        $this->assertStock(10);

        $this->assertSame(
            $before,
            $this->movementCount()
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 15: Invalid Adjustment Type
    |--------------------------------------------------------------------------
    */

    public function test_invalid_adjustment_type_is_rejected(): void
    {
        $before = $this->movementCount();

        $this->postJson(
            $this->adjustmentUrl(),
            $this->payload('invalid_type', 5)
        )->assertUnprocessable()
            ->assertJsonValidationErrors('type');

        $this->assertStock(10);

        $this->assertSame(
            $before,
            $this->movementCount()
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 16: Restricted System Movement Types
    |--------------------------------------------------------------------------
    */

    public function test_system_movement_types_cannot_be_submitted_manually(): void
    {
        $before = $this->movementCount();

        $restrictedTypes = [
            'opening_balance',
            'reservation',
            'reservation_release',
            'reservation_expiry',
            'sale',
            'return_restock',
        ];

        foreach ($restrictedTypes as $type) {

            $this->postJson(
                $this->adjustmentUrl(),
                $this->payload($type, 5)
            )->assertUnprocessable()
                ->assertJsonValidationErrors('type');
        }

        $this->assertStock(10);

        $this->assertSame(
            $before,
            $this->movementCount()
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 17: Invalid Operation Identifier
    |--------------------------------------------------------------------------
    */

    public function test_invalid_operation_identifier_is_rejected(): void
    {
        $before = $this->movementCount();

        $payload = $this->payload();

        $payload['operation_id'] = 'invalid-uuid';

        $this->postJson(
            $this->adjustmentUrl(),
            $payload
        )->assertUnprocessable()
            ->assertJsonValidationErrors('operation_id');

        $this->assertStock(10);

        $this->assertSame(
            $before,
            $this->movementCount()
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 18: Duplicate Operation Protection
    |--------------------------------------------------------------------------
    */

    public function test_duplicate_operation_does_not_adjust_stock_twice(): void
    {
        $before = $this->movementCount();

        $payload = $this->payload(
            'restock',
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

        $this->assertStock(15);

        $this->assertSame(
            $before + 1,
            $this->movementCount()
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 19: Conflicting Operation Identifier
    |--------------------------------------------------------------------------
    */

    public function test_operation_identifier_cannot_be_reused_with_different_quantity(): void
    {
        $before = $this->movementCount();

        $payload = $this->payload(
            'restock',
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

        $payload['quantity'] = 50;

        $this->postJson(
            $this->adjustmentUrl(),
            $payload
        )->assertUnprocessable();

        $this->assertStock(15);

        $this->assertSame(
            $before + 1,
            $this->movementCount()
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 20: Inventory Movement Audit Information
    |--------------------------------------------------------------------------
    */

    public function test_inventory_movement_preserves_audit_information(): void
    {
        $payload = $this->payload(
            'restock',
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

        $movement = $this->latestMovement();

        $this->assertSame(
            $this->variant->sku,
            $movement->variant_sku
        );

        $this->assertSame(
            $this->variant->product->name,
            $movement->product_name
        );

        $this->assertSame(
            $this->variant->color,
            $movement->color
        );

        $this->assertSame(
            $this->variant->size,
            $movement->size
        );

        $this->assertSame(
            $this->admin->name,
            $movement->actor_name
        );

        $this->assertSame(
            'admin',
            $movement->actor_type
        );

        $this->assertSame(
            10,
            (int) $movement->available_before
        );

        $this->assertSame(
            15,
            (int) $movement->available_after
        );

        $this->assertSame(
            $payload['reason'],
            $movement->reason
        );

        $this->assertNotNull(
            $movement->created_at
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 21: Movement Modification Protection
    |--------------------------------------------------------------------------
    */

    public function test_inventory_movement_cannot_be_modified_through_model(): void
    {
        $movement = $this->latestMovement();

        $this->expectException(
            LogicException::class
        );

        $movement->forceFill([
            'reason' => 'Unauthorized modification',
        ])->saveOrFail();
    }

    /*
    |--------------------------------------------------------------------------
    | Test 22: Movement Deletion Protection
    |--------------------------------------------------------------------------
    */

    public function test_inventory_movement_cannot_be_deleted_through_model(): void
    {
        $movement = $this->latestMovement();

        $this->expectException(
            LogicException::class
        );

        $movement->delete();
    }

    /*
    |--------------------------------------------------------------------------
    | Test 23: Inactive Product Inventory Adjustment
    |--------------------------------------------------------------------------
    */

    public function test_admin_can_adjust_inactive_product_inventory(): void
    {
        $product = $this->variant->product;

        $product->forceFill([
            'is_active' => false,
        ])->saveOrFail();

        $this->performAdjustment(
            'restock',
            5,
            15
        );

        $this->assertSame(
            'inactive',
            $this->variant->fresh()->inventory_status
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 24: Inactive Variant Inventory Adjustment
    |--------------------------------------------------------------------------
    */

    public function test_admin_can_adjust_inactive_variant_inventory(): void
    {
        $this->variant->forceFill([
            'is_active' => false,
        ])->saveOrFail();

        $this->performAdjustment(
            'restock',
            5,
            15
        );

        $this->assertSame(
            'inactive',
            $this->variant->fresh()->inventory_status
        );
    }
}