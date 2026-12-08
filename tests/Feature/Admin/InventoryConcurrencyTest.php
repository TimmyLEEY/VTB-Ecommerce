<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Address;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\InventoryReservation;
use App\Services\OrderService;
use Database\Seeders\ShippingSeeder;
use Database\Seeders\StoreSettingsSeeder;
use App\Models\User;
use App\Models\ProductVariant;
use App\Models\InventoryMovement;
use App\Services\InventoryService;
use Database\Seeders\ProductSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\ConcurrentInventoryRunner;

use Tests\TestCase;

class InventoryConcurrencyTest extends TestCase
{
    use DatabaseMigrations;

    /*
    |--------------------------------------------------------------------------
    | Create Administrator Fixture
    |--------------------------------------------------------------------------
    */

    private function createAdministrator(): User
    {
        return User::factory()->create([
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
    }

    /*
    |--------------------------------------------------------------------------
    | Create Inventory Fixture
    |--------------------------------------------------------------------------
    */

    private function createInventoryFixture(): ProductVariant
    {
        $this->seed(ProductSeeder::class);

        $variant = ProductVariant::query()
            ->where('sku', 'VTB-TEE-PNK-S')
            ->firstOrFail();

        app(InventoryService::class)
            ->recordOpeningBalance($variant);

        $variant->refresh();

        $this->assertSame(
            10,
            (int) $variant->stock
        );

        $this->assertSame(
            0,
            (int) $variant->reserved_stock
        );

        $this->assertSame(
            10,
            (int) $variant->available_stock
        );

        $this->assertSame(
            0,
            DB::connection()->transactionLevel(),
            'Inventory fixtures must be committed before workers start.'
        );

        return $variant;
    }

    /*
    |--------------------------------------------------------------------------
    | Build Worker Adjustment Operation
    |--------------------------------------------------------------------------
    */

    private function adjustmentOperation(
        ProductVariant $variant,
        User $admin,
        string $type,
        int $quantityChange,
        ?string $operationId = null
    ): array {

        return [
            'action' => 'adjust_stock',

            'variant_id' => $variant->id,

            'admin_id' => $admin->id,

            'type' => $type,

            'quantity_change' => $quantityChange,

            'reason' => 'Concurrent inventory test',

            'operation_id' => $operationId
                ?? (string) Str::uuid(),
        ];
    }




    /*
|--------------------------------------------------------------------------
| Create Customer Checkout Fixture
|--------------------------------------------------------------------------
*/

private function createCustomerCheckoutFixture(
    ProductVariant $variant,
    int $quantity
): array {

    /*
    |--------------------------------------------------------------------------
    | Create Verified Customer
    |--------------------------------------------------------------------------
    */

    $customer = User::factory()->create([
        'role' => 'customer',
        'is_active' => true,
        'email_verified_at' => now(),
        'security_version' => 1,
    ]);

    /*
    |--------------------------------------------------------------------------
    | Create Delivery Address
    |--------------------------------------------------------------------------
    */

    $address = new Address();

    $address->forceFill([
        'user_id' => $customer->id,
        'label' => 'Home',
        'recipient_name' => $customer->name,
        'phone' => '+2348000000000',
        'country_code' => 'NG',
        'state' => 'Lagos',
        'city' => 'Ikeja',
        'address_line_1' => '10 Test Street',
        'is_default' => true,
    ])->saveOrFail();

    /*
    |--------------------------------------------------------------------------
    | Create Independent Shopping Bag
    |--------------------------------------------------------------------------
    */

    $cart = new Cart();

    $cart->forceFill([
        'user_id' => $customer->id,
    ])->saveOrFail();

    /*
    |--------------------------------------------------------------------------
    | Add Product To Shopping Bag
    |--------------------------------------------------------------------------
    */

    $cartItem = new CartItem();

    $cartItem->forceFill([
        'cart_id' => $cart->id,
        'product_variant_id' => $variant->id,
        'quantity' => $quantity,
    ])->saveOrFail();

    /*
    |--------------------------------------------------------------------------
    | Generate Genuine Checkout Preview
    |--------------------------------------------------------------------------
    */

    $preview = app(OrderService::class)
        ->preview(
            $customer,
            $address->id
        );

    $this->assertNotEmpty(
        $preview['checkout_token']
    );

    $this->assertNotEmpty(
        $preview['checkout_fingerprint']
    );

    /*
    |--------------------------------------------------------------------------
    | Return Customer Fixture
    |--------------------------------------------------------------------------
    */

    return [
        'customer' => $customer,

        'address' => $address,

        'cart' => $cart,

        'cart_item' => $cartItem,

        'quantity' => $quantity,

        'preview' => $preview,

        'operation' => [
            'action' => 'create_order',

            'customer_id' => $customer->id,

            'address_id' => $address->id,

            'checkout_token' =>
                $preview['checkout_token'],

            'checkout_fingerprint' =>
                $preview['checkout_fingerprint'],

            'shipping_rate_id' => null,

            'customer_note' => null,
        ],
    ];
}

    /*
    |--------------------------------------------------------------------------
    | Test 1: Independent Database Connection
    |--------------------------------------------------------------------------
    */

    public function test_worker_connects_to_isolated_testing_database(): void
    {
        $runner = new ConcurrentInventoryRunner();

        $result = $runner->ping();

        $this->assertTrue(
            $result['success']
        );

        $this->assertSame(
            'ping',
            $result['action']
        );

        $this->assertSame(
            'testing',
            $result['environment']
        );

        $this->assertSame(
            'vtb_testing',
            $result['database']
        );

        $this->assertNotSame(
            getmypid(),
            $result['process_id']
        );

        $this->assertGreaterThan(
            0,
            $result['connection_id']
        );

        $parentConnection = DB::connection()
            ->selectOne(
                'SELECT CONNECTION_ID() AS connection_id',
                [],
                false
            );

        $this->assertNotSame(
            (int) $parentConnection->connection_id,
            $result['connection_id']
        );

        $this->assertSame(
            0,
            $result['exit_code']
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 2: Concurrent Restocking
    |--------------------------------------------------------------------------
    */

    public function test_concurrent_restocking_preserves_both_stock_increases(): void
    {
        /*
        |--------------------------------------------------------------------------
        | Prepare Committed Test Fixtures
        |--------------------------------------------------------------------------
        */

        $variant = $this->createInventoryFixture();

        $adminA = $this->createAdministrator();

        $adminB = $this->createAdministrator();

        $initialMovementCount = InventoryMovement::query()
            ->where('product_variant_id', $variant->id)
            ->count();

        /*
        |--------------------------------------------------------------------------
        | Start Independent Concurrent Workers
        |--------------------------------------------------------------------------
        */

        $runner = new ConcurrentInventoryRunner();

        $results = $runner->run(
            [
                $this->adjustmentOperation(
                    $variant,
                    $adminA,
                    'restock',
                    20
                ),

                $this->adjustmentOperation(
                    $variant,
                    $adminB,
                    'restock',
                    30
                ),
            ],
            lockedVariantId: $variant->id
        );

        $workerA = $results['worker_1'];

        $workerB = $results['worker_2'];

        /*
        |--------------------------------------------------------------------------
        | Verify Both Workers Succeeded
        |--------------------------------------------------------------------------
        */

        $this->assertTrue(
            $workerA['success'],
            json_encode($workerA)
        );

        $this->assertTrue(
            $workerB['success'],
            json_encode($workerB)
        );

        $this->assertSame(
            0,
            $workerA['exit_code']
        );

        $this->assertSame(
            0,
            $workerB['exit_code']
        );

        /*
        |--------------------------------------------------------------------------
        | Verify Independent Processes
        |--------------------------------------------------------------------------
        */

        $this->assertNotSame(
            $workerA['process_id'],
            $workerB['process_id']
        );

        $this->assertNotSame(
            getmypid(),
            $workerA['process_id']
        );

        $this->assertNotSame(
            getmypid(),
            $workerB['process_id']
        );

        /*
        |--------------------------------------------------------------------------
        | Verify Independent Database Connections
        |--------------------------------------------------------------------------
        */

        $this->assertNotSame(
            $workerA['connection_id'],
            $workerB['connection_id']
        );

        $parentConnection = DB::connection()
            ->selectOne(
                'SELECT CONNECTION_ID() AS connection_id',
                [],
                false
            );

        $this->assertNotSame(
            (int) $parentConnection->connection_id,
            $workerA['connection_id']
        );

        $this->assertNotSame(
            (int) $parentConnection->connection_id,
            $workerB['connection_id']
        );

        /*
        |--------------------------------------------------------------------------
        | Verify Overlapping Worker Operation Windows
        |--------------------------------------------------------------------------
        */

        $this->assertLessThan(
            $workerB['finished_at'],
            $workerA['started_at']
        );

        $this->assertLessThan(
            $workerA['finished_at'],
            $workerB['started_at']
        );

        /*
        |--------------------------------------------------------------------------
        | Verify Separate Inventory Movements
        |--------------------------------------------------------------------------
        */

        $this->assertNotSame(
            $workerA['movement_id'],
            $workerB['movement_id']
        );

        /*
        |--------------------------------------------------------------------------
        | Verify Final Inventory Balances
        |--------------------------------------------------------------------------
        */

        $variant->refresh();

        $this->assertSame(
            60,
            (int) $variant->stock
        );

        $this->assertSame(
            0,
            (int) $variant->reserved_stock
        );

        $this->assertSame(
            60,
            (int) $variant->available_stock
        );

        /*
        |--------------------------------------------------------------------------
        | Verify Inventory Movement Count
        |--------------------------------------------------------------------------
        */

        $this->assertSame(
            $initialMovementCount + 2,
            InventoryMovement::query()
                ->where(
                    'product_variant_id',
                    $variant->id
                )
                ->count()
        );

        $movements = InventoryMovement::query()
            ->where(
                'product_variant_id',
                $variant->id
            )
            ->where('type', 'restock')
            ->orderBy('id')
            ->get();

        $this->assertCount(
            2,
            $movements
        );

        $this->assertSame(
            50,
            (int) $movements->sum('stock_change')
        );

        $this->assertSame(
            0,
            (int) $movements->sum('reserved_change')
        );

        /*
        |--------------------------------------------------------------------------
        | Verify Continuous Inventory Audit Trail
        |--------------------------------------------------------------------------
        */

        $firstMovement = $movements->first();

        $secondMovement = $movements->last();

        $this->assertSame(
            10,
            (int) $firstMovement->stock_before
        );

        $this->assertSame(
            (int) $firstMovement->stock_after,
            (int) $secondMovement->stock_before
        );

        $this->assertSame(
            60,
            (int) $secondMovement->stock_after
        );

        /*
        |--------------------------------------------------------------------------
        | Verify Every Movement Balance
        |--------------------------------------------------------------------------
        */

        foreach ($movements as $movement) {

            $this->assertSame(
                (int) $movement->stock_before
                    + (int) $movement->stock_change,
                (int) $movement->stock_after
            );

            $this->assertSame(
                0,
                (int) $movement->reserved_before
            );

            $this->assertSame(
                0,
                (int) $movement->reserved_after
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Verify Administrator Attribution
        |--------------------------------------------------------------------------
        */

        $this->assertDatabaseHas(
            'inventory_movements',
            [
                'id' => $workerA['movement_id'],
                'product_variant_id' => $variant->id,
                'type' => 'restock',
                'stock_change' => 20,
                'performed_by' => $adminA->id,
            ]
        );

        $this->assertDatabaseHas(
            'inventory_movements',
            [
                'id' => $workerB['movement_id'],
                'product_variant_id' => $variant->id,
                'type' => 'restock',
                'stock_change' => 30,
                'performed_by' => $adminB->id,
            ]
        );

        /*
        |--------------------------------------------------------------------------
        | Verify Coordinator Transaction Cleanup
        |--------------------------------------------------------------------------
        */

        $this->assertSame(
            0,
            DB::connection()->transactionLevel(),
            'The coordinator must release its database transaction.'
        );
    }


    /*
|--------------------------------------------------------------------------
| Test 3: Concurrent Stock Reduction
|--------------------------------------------------------------------------
*/

public function test_concurrent_stock_reduction_prevents_negative_stock(): void
{
    $variant = $this->createInventoryFixture();

    $adminA = $this->createAdministrator();

    $adminB = $this->createAdministrator();

    $initialMovementCount = InventoryMovement::query()
        ->where('product_variant_id', $variant->id)
        ->count();

    /*
    |--------------------------------------------------------------------------
    | Start Competing Stock Reduction Operations
    |--------------------------------------------------------------------------
    */

    $runner = new ConcurrentInventoryRunner();

    $results = $runner->run(
        [
            $this->adjustmentOperation(
                $variant,
                $adminA,
                'adjustment_decrease',
                -7
            ),

            $this->adjustmentOperation(
                $variant,
                $adminB,
                'adjustment_decrease',
                -7
            ),
        ],
        lockedVariantId: $variant->id
    );

    $workerA = $results['worker_1'];

    $workerB = $results['worker_2'];

    /*
    |--------------------------------------------------------------------------
    | Verify Independent Worker Processes
    |--------------------------------------------------------------------------
    */

    $this->assertNotSame(
        $workerA['process_id'],
        $workerB['process_id']
    );

    $this->assertNotSame(
        $workerA['connection_id'],
        $workerB['connection_id']
    );

    /*
    |--------------------------------------------------------------------------
    | Verify Exactly One Successful Operation
    |--------------------------------------------------------------------------
    */

    $successfulWorkers = array_values(
        array_filter(
            $results,
            fn (array $result): bool =>
                $result['success'] === true
        )
    );

    $failedWorkers = array_values(
        array_filter(
            $results,
            fn (array $result): bool =>
                $result['success'] === false
        )
    );

    $this->assertCount(
        1,
        $successfulWorkers,
        json_encode($results)
    );

    $this->assertCount(
        1,
        $failedWorkers,
        json_encode($results)
    );

    $successfulWorker = $successfulWorkers[0];

    $failedWorker = $failedWorkers[0];

    /*
    |--------------------------------------------------------------------------
    | Verify Successful Worker
    |--------------------------------------------------------------------------
    */

    $this->assertSame(
        0,
        $successfulWorker['exit_code']
    );

    $this->assertSame(
        10,
        $successfulWorker['stock_before']
    );

    $this->assertSame(
        3,
        $successfulWorker['stock_after']
    );

    /*
    |--------------------------------------------------------------------------
    | Verify Rejected Worker
    |--------------------------------------------------------------------------
    */

    $this->assertSame(
        2,
        $failedWorker['exit_code']
    );

    $this->assertSame(
        'validation',
        $failedWorker['error_type']
    );

    $this->assertNotEmpty(
        $failedWorker['errors']
    );

    $this->assertArrayNotHasKey(
        'movement_id',
        $failedWorker
    );

    /*
    |--------------------------------------------------------------------------
    | Verify Overlapping Operation Windows
    |--------------------------------------------------------------------------
    */

    $this->assertNotNull(
        $workerA['started_at']
    );

    $this->assertNotNull(
        $workerB['started_at']
    );

    $this->assertLessThan(
        $workerB['finished_at'],
        $workerA['started_at']
    );

    $this->assertLessThan(
        $workerA['finished_at'],
        $workerB['started_at']
    );

    /*
    |--------------------------------------------------------------------------
    | Verify Final Inventory Balances
    |--------------------------------------------------------------------------
    */

    $variant->refresh();

    $this->assertSame(
        3,
        (int) $variant->stock
    );

    $this->assertSame(
        0,
        (int) $variant->reserved_stock
    );

    $this->assertSame(
        3,
        (int) $variant->available_stock
    );

    $this->assertGreaterThanOrEqual(
        0,
        (int) $variant->stock
    );

    $this->assertSame(
        'low_stock',
        $variant->inventory_status
    );

    /*
    |--------------------------------------------------------------------------
    | Verify Failed Operation Created No Movement
    |--------------------------------------------------------------------------
    */

    $this->assertSame(
        $initialMovementCount + 1,
        InventoryMovement::query()
            ->where('product_variant_id', $variant->id)
            ->count()
    );

    $movements = InventoryMovement::query()
        ->where('product_variant_id', $variant->id)
        ->where('type', 'adjustment_decrease')
        ->get();

    $this->assertCount(
        1,
        $movements
    );

    $movement = $movements->first();

    /*
    |--------------------------------------------------------------------------
    | Verify Audit Trail Integrity
    |--------------------------------------------------------------------------
    */

    $this->assertSame(
        $successfulWorker['movement_id'],
        $movement->id
    );

    $this->assertSame(
        -7,
        (int) $movement->stock_change
    );

    $this->assertSame(
        10,
        (int) $movement->stock_before
    );

    $this->assertSame(
        3,
        (int) $movement->stock_after
    );

    $this->assertSame(
        0,
        (int) $movement->reserved_change
    );

    $this->assertSame(
        0,
        (int) $movement->reserved_before
    );

    $this->assertSame(
        0,
        (int) $movement->reserved_after
    );

    /*
    |--------------------------------------------------------------------------
    | Verify Correct Administrator Attribution
    |--------------------------------------------------------------------------
    */

    $winningAdmin = $successfulWorker['worker_id'] === 'worker_1'
        ? $adminA
        : $adminB;

    $losingAdmin = $failedWorker['worker_id'] === 'worker_1'
        ? $adminA
        : $adminB;

    $this->assertDatabaseHas(
        'inventory_movements',
        [
            'id' => $movement->id,
            'product_variant_id' => $variant->id,
            'type' => 'adjustment_decrease',
            'stock_change' => -7,
            'performed_by' => $winningAdmin->id,
        ]
    );

    $this->assertDatabaseMissing(
        'inventory_movements',
        [
            'product_variant_id' => $variant->id,
            'type' => 'adjustment_decrease',
            'performed_by' => $losingAdmin->id,
        ]
    );

    /*
    |--------------------------------------------------------------------------
    | Verify Transaction Cleanup
    |--------------------------------------------------------------------------
    */

    $this->assertSame(
        0,
        DB::connection()->transactionLevel()
    );
}



/*
|--------------------------------------------------------------------------
| Test 4: Concurrent Duplicate Operation Protection
|--------------------------------------------------------------------------
*/

public function test_concurrent_duplicate_operations_only_adjust_stock_once(): void
{
    $variant = $this->createInventoryFixture();

    $admin = $this->createAdministrator();

    $operationId = (string) Str::uuid();

    $initialMovementCount = InventoryMovement::query()
        ->where('product_variant_id', $variant->id)
        ->count();

    $operation = $this->adjustmentOperation(
        $variant,
        $admin,
        'restock',
        20,
        $operationId
    );

    $runner = new ConcurrentInventoryRunner();

    $results = $runner->run(
        [
            $operation,
            $operation,
        ],
        lockedVariantId: $variant->id
    );

    $workerA = $results['worker_1'];

    $workerB = $results['worker_2'];

    /*
    |--------------------------------------------------------------------------
    | Verify Both Requests Return Successfully
    |--------------------------------------------------------------------------
    */

    $this->assertTrue(
        $workerA['success'],
        json_encode($workerA)
    );

    $this->assertTrue(
        $workerB['success'],
        json_encode($workerB)
    );

    $this->assertSame(
        0,
        $workerA['exit_code']
    );

    $this->assertSame(
        0,
        $workerB['exit_code']
    );

    /*
    |--------------------------------------------------------------------------
    | Verify Independent Processes
    |--------------------------------------------------------------------------
    */

    $this->assertNotSame(
        $workerA['process_id'],
        $workerB['process_id']
    );

    $this->assertNotSame(
        $workerA['connection_id'],
        $workerB['connection_id']
    );

    /*
    |--------------------------------------------------------------------------
    | Verify Overlapping Operations
    |--------------------------------------------------------------------------
    */

    $this->assertLessThan(
        $workerB['finished_at'],
        $workerA['started_at']
    );

    $this->assertLessThan(
        $workerA['finished_at'],
        $workerB['started_at']
    );

    /*
    |--------------------------------------------------------------------------
    | Verify Both Requests Return The Same Movement
    |--------------------------------------------------------------------------
    */

    $this->assertSame(
        $workerA['movement_id'],
        $workerB['movement_id']
    );

    $this->assertSame(
        10,
        $workerA['stock_before']
    );

    $this->assertSame(
        10,
        $workerB['stock_before']
    );

    $this->assertSame(
        30,
        $workerA['stock_after']
    );

    $this->assertSame(
        30,
        $workerB['stock_after']
    );

    /*
    |--------------------------------------------------------------------------
    | Verify Stock Was Only Increased Once
    |--------------------------------------------------------------------------
    */

    $variant->refresh();

    $this->assertSame(
        30,
        (int) $variant->stock
    );

    $this->assertSame(
        0,
        (int) $variant->reserved_stock
    );

    $this->assertSame(
        30,
        (int) $variant->available_stock
    );

    /*
    |--------------------------------------------------------------------------
    | Verify Only One Movement Was Created
    |--------------------------------------------------------------------------
    */

    $this->assertSame(
        $initialMovementCount + 1,
        InventoryMovement::query()
            ->where('product_variant_id', $variant->id)
            ->count()
    );

    $movements = InventoryMovement::query()
        ->where('product_variant_id', $variant->id)
        ->where('type', 'restock')
        ->get();

    $this->assertCount(
        1,
        $movements
    );

    $movement = $movements->first();

    $this->assertSame(
        20,
        (int) $movement->stock_change
    );

    $this->assertSame(
        10,
        (int) $movement->stock_before
    );

    $this->assertSame(
        30,
        (int) $movement->stock_after
    );

    $this->assertSame(
        'admin-adjustment:' . $operationId,
        $movement->idempotency_key
    );

    $this->assertDatabaseHas(
        'inventory_movements',
        [
            'id' => $workerA['movement_id'],
            'product_variant_id' => $variant->id,
            'type' => 'restock',
            'stock_change' => 20,
            'performed_by' => $admin->id,
        ]
    );

    /*
    |--------------------------------------------------------------------------
    | Verify Transaction Cleanup
    |--------------------------------------------------------------------------
    */

    $this->assertSame(
        0,
        DB::connection()->transactionLevel()
    );
}

/*
|--------------------------------------------------------------------------
| Test 5: Concurrent Conflicting Operation Protection
|--------------------------------------------------------------------------
*/

public function test_concurrent_conflicting_operations_reject_reused_operation_id(): void
{
    $variant = $this->createInventoryFixture();

    $admin = $this->createAdministrator();

    $operationId = (string) Str::uuid();

    $initialMovementCount = InventoryMovement::query()
        ->where('product_variant_id', $variant->id)
        ->count();

    /*
    |--------------------------------------------------------------------------
    | Same Operation ID But Different Quantities
    |--------------------------------------------------------------------------
    */

    $runner = new ConcurrentInventoryRunner();

    $results = $runner->run(
        [
            $this->adjustmentOperation(
                $variant,
                $admin,
                'restock',
                20,
                $operationId
            ),

            $this->adjustmentOperation(
                $variant,
                $admin,
                'restock',
                50,
                $operationId
            ),
        ],
        lockedVariantId: $variant->id
    );

    $workerA = $results['worker_1'];

    $workerB = $results['worker_2'];

    /*
    |--------------------------------------------------------------------------
    | Verify Independent Workers
    |--------------------------------------------------------------------------
    */

    $this->assertNotSame(
        $workerA['process_id'],
        $workerB['process_id']
    );

    $this->assertNotSame(
        $workerA['connection_id'],
        $workerB['connection_id']
    );

    /*
    |--------------------------------------------------------------------------
    | Verify Exactly One Successful Operation
    |--------------------------------------------------------------------------
    */

    $successfulWorkers = array_values(
        array_filter(
            $results,
            fn (array $result): bool =>
                $result['success'] === true
        )
    );

    $failedWorkers = array_values(
        array_filter(
            $results,
            fn (array $result): bool =>
                $result['success'] === false
        )
    );

    $this->assertCount(
        1,
        $successfulWorkers,
        json_encode($results)
    );

    $this->assertCount(
        1,
        $failedWorkers,
        json_encode($results)
    );

    $successfulWorker = $successfulWorkers[0];

    $failedWorker = $failedWorkers[0];

    /*
    |--------------------------------------------------------------------------
    | Verify Conflicting Request Was Rejected
    |--------------------------------------------------------------------------
    */

    $this->assertSame(
        0,
        $successfulWorker['exit_code']
    );

    $this->assertSame(
        2,
        $failedWorker['exit_code']
    );

    $this->assertSame(
        'validation',
        $failedWorker['error_type']
    );

    $this->assertNotEmpty(
        $failedWorker['errors']
    );

    $this->assertStringContainsString(
        'This operation identifier has already been used.',
        json_encode($failedWorker['errors'])
    );

    $this->assertArrayNotHasKey(
        'movement_id',
        $failedWorker
    );

    /*
    |--------------------------------------------------------------------------
    | Verify Overlapping Operation Windows
    |--------------------------------------------------------------------------
    */

    $this->assertNotNull(
        $workerA['started_at']
    );

    $this->assertNotNull(
        $workerB['started_at']
    );

    $this->assertLessThan(
        $workerB['finished_at'],
        $workerA['started_at']
    );

    $this->assertLessThan(
        $workerA['finished_at'],
        $workerB['started_at']
    );

    /*
    |--------------------------------------------------------------------------
    | Determine Which Operation Succeeded
    |--------------------------------------------------------------------------
    */

    $expectedIncrease =
        $successfulWorker['worker_id'] === 'worker_1'
            ? 20
            : 50;

    $expectedStock = 10 + $expectedIncrease;

    /*
    |--------------------------------------------------------------------------
    | Verify Final Inventory Balances
    |--------------------------------------------------------------------------
    */

    $variant->refresh();

    $this->assertSame(
        $expectedStock,
        (int) $variant->stock
    );

    $this->assertSame(
        0,
        (int) $variant->reserved_stock
    );

    $this->assertSame(
        $expectedStock,
        (int) $variant->available_stock
    );

    $this->assertSame(
        10,
        $successfulWorker['stock_before']
    );

    $this->assertSame(
        $expectedStock,
        $successfulWorker['stock_after']
    );

    /*
    |--------------------------------------------------------------------------
    | Verify Only One Movement Was Created
    |--------------------------------------------------------------------------
    */

    $this->assertSame(
        $initialMovementCount + 1,
        InventoryMovement::query()
            ->where('product_variant_id', $variant->id)
            ->count()
    );

    $movements = InventoryMovement::query()
        ->where('product_variant_id', $variant->id)
        ->where('type', 'restock')
        ->get();

    $this->assertCount(
        1,
        $movements
    );

    $movement = $movements->first();

    /*
    |--------------------------------------------------------------------------
    | Verify Audit Trail
    |--------------------------------------------------------------------------
    */

    $this->assertSame(
        $successfulWorker['movement_id'],
        $movement->id
    );

    $this->assertSame(
        $expectedIncrease,
        (int) $movement->stock_change
    );

    $this->assertSame(
        10,
        (int) $movement->stock_before
    );

    $this->assertSame(
        $expectedStock,
        (int) $movement->stock_after
    );

    $this->assertSame(
        'admin-adjustment:' . $operationId,
        $movement->idempotency_key
    );

    $this->assertDatabaseHas(
        'inventory_movements',
        [
            'id' => $movement->id,
            'product_variant_id' => $variant->id,
            'type' => 'restock',
            'stock_change' => $expectedIncrease,
            'performed_by' => $admin->id,
        ]
    );

    /*
    |--------------------------------------------------------------------------
    | Verify Transaction Cleanup
    |--------------------------------------------------------------------------
    */

    $this->assertSame(
        0,
        DB::connection()->transactionLevel()
    );
}


/*
|--------------------------------------------------------------------------
| Test 6: Concurrent Customer Checkout
|--------------------------------------------------------------------------
*/

public function test_concurrent_customers_cannot_reserve_more_than_available_stock(): void
{
    /*
    |--------------------------------------------------------------------------
    | Prepare Checkout Configuration
    |--------------------------------------------------------------------------
    */

    config([
        'checkout.reservation_minutes' => 30,
        'checkout.currency' => 'NGN',
    ]);

    $this->seed([
        StoreSettingsSeeder::class,
        ShippingSeeder::class,
    ]);

    $variant = $this->createInventoryFixture();

    /*
    |--------------------------------------------------------------------------
    | Create Two Independent Customer Fixtures
    |--------------------------------------------------------------------------
    */

    $customerA = $this->createCustomerCheckoutFixture(
        $variant,
        7
    );

    $customerB = $this->createCustomerCheckoutFixture(
        $variant,
        7
    );

    /*
    |--------------------------------------------------------------------------
    | Verify Independent Customers And Checkout Sessions
    |--------------------------------------------------------------------------
    */

    $this->assertNotSame(
        $customerA['customer']->id,
        $customerB['customer']->id
    );

    $this->assertNotSame(
        $customerA['cart']->id,
        $customerB['cart']->id
    );

    $this->assertNotSame(
        $customerA['preview']['checkout_token'],
        $customerB['preview']['checkout_token']
    );

    /*
    |--------------------------------------------------------------------------
    | Verify Preview Did Not Reserve Inventory
    |--------------------------------------------------------------------------
    */

    $variant->refresh();

    $this->assertSame(
        10,
        (int) $variant->stock
    );

    $this->assertSame(
        0,
        (int) $variant->reserved_stock
    );

    $this->assertSame(
        10,
        (int) $variant->available_stock
    );

    $this->assertSame(
        0,
        DB::connection()->transactionLevel()
    );

    $initialOrderCount = Order::query()->count();

    $initialMovementCount = InventoryMovement::query()
        ->where('product_variant_id', $variant->id)
        ->count();

    /*
    |--------------------------------------------------------------------------
    | Execute Both Customer Checkouts Concurrently
    |--------------------------------------------------------------------------
    */

    $runner = new ConcurrentInventoryRunner();

    $results = $runner->run(
        [
            $customerA['operation'],
            $customerB['operation'],
        ],
        lockedVariantId: $variant->id
    );

    $workerA = $results['worker_1'];

    $workerB = $results['worker_2'];

    /*
    |--------------------------------------------------------------------------
    | Verify Independent Processes And Connections
    |--------------------------------------------------------------------------
    */

    $this->assertNotSame(
        $workerA['process_id'],
        $workerB['process_id']
    );

    $this->assertNotSame(
        $workerA['connection_id'],
        $workerB['connection_id']
    );

    /*
    |--------------------------------------------------------------------------
    | Verify Overlapping Checkout Windows
    |--------------------------------------------------------------------------
    */

    $this->assertNotNull(
        $workerA['started_at']
    );

    $this->assertNotNull(
        $workerB['started_at']
    );

    $this->assertLessThan(
        $workerB['finished_at'],
        $workerA['started_at']
    );

    $this->assertLessThan(
        $workerA['finished_at'],
        $workerB['started_at']
    );

    /*
    |--------------------------------------------------------------------------
    | Identify Successful And Rejected Workers
    |--------------------------------------------------------------------------
    */

    $successfulWorkers = array_values(
        array_filter(
            $results,
            fn (array $result): bool =>
                $result['success'] === true
        )
    );

    $failedWorkers = array_values(
        array_filter(
            $results,
            fn (array $result): bool =>
                $result['success'] === false
        )
    );

    $this->assertCount(
        1,
        $successfulWorkers,
        json_encode($results)
    );

    $this->assertCount(
        1,
        $failedWorkers,
        json_encode($results)
    );

    $successfulWorker = $successfulWorkers[0];

    $failedWorker = $failedWorkers[0];

    /*
    |--------------------------------------------------------------------------
    | Verify Successful Checkout
    |--------------------------------------------------------------------------
    */

    $this->assertSame(
        0,
        $successfulWorker['exit_code']
    );

    $this->assertSame(
        'create_order',
        $successfulWorker['action']
    );

    $this->assertSame(
        OrderStatus::AwaitingPayment->value,
        $successfulWorker['order_status']
    );

    $this->assertSame(
        PaymentStatus::Unpaid->value,
        $successfulWorker['payment_status']
    );

    $this->assertSame(
        1,
        $successfulWorker['order_items_count']
    );

    $this->assertSame(
        1,
        $successfulWorker['reservation_count']
    );

    $this->assertSame(
        7,
        $successfulWorker['reserved_quantity']
    );

    $this->assertGreaterThan(
        0,
        $successfulWorker['total_minor']
    );

    /*
    |--------------------------------------------------------------------------
    | Verify Rejected Checkout
    |--------------------------------------------------------------------------
    */

    $this->assertSame(
        2,
        $failedWorker['exit_code']
    );

    $this->assertSame(
        'validation',
        $failedWorker['error_type']
    );

    $this->assertArrayHasKey(
        'cart',
        $failedWorker['errors']
    );

    $this->assertArrayNotHasKey(
        'order_id',
        $failedWorker
    );

    /*
    |--------------------------------------------------------------------------
    | Identify Winning And Losing Customers
    |--------------------------------------------------------------------------
    */

    $winningCustomer =
        $successfulWorker['worker_id'] === 'worker_1'
            ? $customerA
            : $customerB;

    $losingCustomer =
        $failedWorker['worker_id'] === 'worker_1'
            ? $customerA
            : $customerB;

    /*
    |--------------------------------------------------------------------------
    | Verify Final Inventory Balances
    |--------------------------------------------------------------------------
    */

    $variant->refresh();

    $this->assertSame(
        10,
        (int) $variant->stock
    );

    $this->assertSame(
        7,
        (int) $variant->reserved_stock
    );

    $this->assertSame(
        3,
        (int) $variant->available_stock
    );

    $this->assertLessThanOrEqual(
        (int) $variant->stock,
        (int) $variant->reserved_stock
    );

    $this->assertSame(
        'low_stock',
        $variant->inventory_status
    );

    /*
    |--------------------------------------------------------------------------
    | Verify Only One Order Was Created
    |--------------------------------------------------------------------------
    */

    $this->assertSame(
        $initialOrderCount + 1,
        Order::query()->count()
    );

    $order = Order::query()
        ->findOrFail(
            $successfulWorker['order_id']
        );

    $this->assertSame(
        (int) $winningCustomer['customer']->id,
        (int) $order->user_id
    );

    $this->assertSame(
        $winningCustomer['preview']['checkout_token'],
        $order->checkout_token
    );

    $this->assertSame(
        OrderStatus::AwaitingPayment,
        $order->status
    );

    $this->assertSame(
        PaymentStatus::Unpaid,
        $order->payment_status
    );

    $this->assertSame(
        0,
        (int) $order->paid_minor
    );

    $this->assertDatabaseMissing(
        'orders',
        [
            'user_id' =>
                $losingCustomer['customer']->id,
        ]
    );

    /*
    |--------------------------------------------------------------------------
    | Verify Order Item Integrity
    |--------------------------------------------------------------------------
    */

    $this->assertSame(
        1,
        OrderItem::query()
            ->where('order_id', $order->id)
            ->count()
    );

    $this->assertDatabaseHas(
        'order_items',
        [
            'order_id' => $order->id,
            'product_variant_id' => $variant->id,
            'quantity' => 7,
        ]
    );

    /*
    |--------------------------------------------------------------------------
    | Verify Inventory Reservation Integrity
    |--------------------------------------------------------------------------
    */

    $reservations = InventoryReservation::query()
        ->where('product_variant_id', $variant->id)
        ->get();

    $this->assertCount(
        1,
        $reservations
    );

    $reservation = $reservations->first();

    $this->assertSame(
        (int) $order->id,
        (int) $reservation->order_id
    );

    $this->assertSame(
        7,
        (int) $reservation->quantity
    );

    $this->assertDatabaseHas(
        'inventory_reservations',
        [
            'order_id' => $order->id,
            'product_variant_id' => $variant->id,
            'quantity' => 7,
            'status' => 'active',
        ]
    );

    /*
    |--------------------------------------------------------------------------
    | Verify Inventory Audit Trail
    |--------------------------------------------------------------------------
    */

    $this->assertSame(
        $initialMovementCount + 1,
        InventoryMovement::query()
            ->where(
                'product_variant_id',
                $variant->id
            )
            ->count()
    );

    $movements = InventoryMovement::query()
        ->where('product_variant_id', $variant->id)
        ->where('type', 'reservation')
        ->get();

    $this->assertCount(
        1,
        $movements
    );

    $movement = $movements->first();

    $this->assertSame(
        (int) $order->id,
        (int) $movement->order_id
    );

    $this->assertSame(
        0,
        (int) $movement->stock_change
    );

    $this->assertSame(
        7,
        (int) $movement->reserved_change
    );

    $this->assertSame(
        10,
        (int) $movement->stock_before
    );

    $this->assertSame(
        10,
        (int) $movement->stock_after
    );

    $this->assertSame(
        0,
        (int) $movement->reserved_before
    );

    $this->assertSame(
        7,
        (int) $movement->reserved_after
    );

    /*
    |--------------------------------------------------------------------------
    | Verify Both Shopping Bags Remain Intact
    |--------------------------------------------------------------------------
    */

    $this->assertDatabaseHas(
        'cart_items',
        [
            'cart_id' => $customerA['cart']->id,
            'product_variant_id' => $variant->id,
            'quantity' => 7,
        ]
    );

    $this->assertDatabaseHas(
        'cart_items',
        [
            'cart_id' => $customerB['cart']->id,
            'product_variant_id' => $variant->id,
            'quantity' => 7,
        ]
    );

    /*
    |--------------------------------------------------------------------------
    | Verify Coordinator Transaction Cleanup
    |--------------------------------------------------------------------------
    */

    $this->assertSame(
        0,
        DB::connection()->transactionLevel()
    );
}


/*
|--------------------------------------------------------------------------
| Test 7: Customer Checkout Versus Administrator Adjustment
|--------------------------------------------------------------------------
*/

public function test_concurrent_checkout_and_admin_adjustment_preserve_inventory_integrity(): void
{
    /*
    |--------------------------------------------------------------------------
    | Prepare Checkout Configuration
    |--------------------------------------------------------------------------
    */

    config([
        'checkout.reservation_minutes' => 30,
        'checkout.currency' => 'NGN',
    ]);

    $this->seed([
        StoreSettingsSeeder::class,
        ShippingSeeder::class,
    ]);

    $variant = $this->createInventoryFixture();

    /*
    |--------------------------------------------------------------------------
    | Create Customer And Administrator Fixtures
    |--------------------------------------------------------------------------
    */

    $customer = $this->createCustomerCheckoutFixture(
        $variant,
        6
    );

    $admin = $this->createAdministrator();

    $operationId = (string) Str::uuid();

    $initialOrderCount = Order::query()->count();

    $initialMovementCount = InventoryMovement::query()
        ->where('product_variant_id', $variant->id)
        ->count();

    /*
    |--------------------------------------------------------------------------
    | Verify Initial Inventory
    |--------------------------------------------------------------------------
    */

    $variant->refresh();

    $this->assertSame(
        10,
        (int) $variant->stock
    );

    $this->assertSame(
        0,
        (int) $variant->reserved_stock
    );

    $this->assertSame(
        10,
        (int) $variant->available_stock
    );

    $this->assertSame(
        0,
        DB::connection()->transactionLevel()
    );

    /*
    |--------------------------------------------------------------------------
    | Execute Competing Operations
    |--------------------------------------------------------------------------
    */

    $runner = new ConcurrentInventoryRunner();

    $results = $runner->run(
        [
            $customer['operation'],

            $this->adjustmentOperation(
                $variant,
                $admin,
                'damage',
                -5,
                $operationId
            ),
        ],
        lockedVariantId: $variant->id
    );

    $customerWorker = $results['worker_1'];

    $adminWorker = $results['worker_2'];

    /*
    |--------------------------------------------------------------------------
    | Verify Independent Workers
    |--------------------------------------------------------------------------
    */

    $this->assertNotSame(
        $customerWorker['process_id'],
        $adminWorker['process_id']
    );

    $this->assertNotSame(
        $customerWorker['connection_id'],
        $adminWorker['connection_id']
    );

    /*
    |--------------------------------------------------------------------------
    | Verify Overlapping Operation Windows
    |--------------------------------------------------------------------------
    */

    $this->assertNotNull(
        $customerWorker['started_at']
    );

    $this->assertNotNull(
        $adminWorker['started_at']
    );

    $this->assertLessThan(
        $adminWorker['finished_at'],
        $customerWorker['started_at']
    );

    $this->assertLessThan(
        $customerWorker['finished_at'],
        $adminWorker['started_at']
    );

    /*
    |--------------------------------------------------------------------------
    | Verify Exactly One Successful Operation
    |--------------------------------------------------------------------------
    */

    $successfulWorkers = array_values(
        array_filter(
            $results,
            fn (array $result): bool =>
                $result['success'] === true
        )
    );

    $failedWorkers = array_values(
        array_filter(
            $results,
            fn (array $result): bool =>
                $result['success'] === false
        )
    );

    $this->assertCount(
        1,
        $successfulWorkers,
        json_encode($results)
    );

    $this->assertCount(
        1,
        $failedWorkers,
        json_encode($results)
    );

    $successfulWorker = $successfulWorkers[0];

    $failedWorker = $failedWorkers[0];

    $this->assertSame(
        0,
        $successfulWorker['exit_code']
    );

    $this->assertSame(
        2,
        $failedWorker['exit_code']
    );

    $this->assertSame(
        'validation',
        $failedWorker['error_type']
    );

    $this->assertNotEmpty(
        $failedWorker['errors']
    );

    $variant->refresh();

    /*
    |--------------------------------------------------------------------------
    | Outcome A: Customer Checkout Succeeded
    |--------------------------------------------------------------------------
    */

    if ($customerWorker['success']) {

        $this->assertFalse(
            $adminWorker['success']
        );

        $this->assertSame(
            'create_order',
            $customerWorker['action']
        );

        /*
        |--------------------------------------------------------------------------
        | Verify Reserved Inventory
        |--------------------------------------------------------------------------
        */

        $this->assertSame(
            10,
            (int) $variant->stock
        );

        $this->assertSame(
            6,
            (int) $variant->reserved_stock
        );

        $this->assertSame(
            4,
            (int) $variant->available_stock
        );

        /*
        |--------------------------------------------------------------------------
        | Verify Customer Order
        |--------------------------------------------------------------------------
        */

        $this->assertSame(
            $initialOrderCount + 1,
            Order::query()->count()
        );

        $order = Order::query()
            ->findOrFail(
                $customerWorker['order_id']
            );

        $this->assertSame(
            (int) $customer['customer']->id,
            (int) $order->user_id
        );

        $this->assertSame(
            OrderStatus::AwaitingPayment,
            $order->status
        );

        $this->assertSame(
            PaymentStatus::Unpaid,
            $order->payment_status
        );

        $this->assertSame(
            0,
            (int) $order->paid_minor
        );

        $this->assertDatabaseHas(
            'order_items',
            [
                'order_id' => $order->id,
                'product_variant_id' => $variant->id,
                'quantity' => 6,
            ]
        );

        /*
        |--------------------------------------------------------------------------
        | Verify Active Reservation
        |--------------------------------------------------------------------------
        */

        $this->assertDatabaseHas(
            'inventory_reservations',
            [
                'order_id' => $order->id,
                'product_variant_id' => $variant->id,
                'quantity' => 6,
                'status' => 'active',
            ]
        );

        $this->assertSame(
            1,
            InventoryReservation::query()
                ->where(
                    'product_variant_id',
                    $variant->id
                )
                ->count()
        );

        /*
        |--------------------------------------------------------------------------
        | Verify Reservation Movement
        |--------------------------------------------------------------------------
        */

        $this->assertDatabaseHas(
            'inventory_movements',
            [
                'order_id' => $order->id,
                'product_variant_id' => $variant->id,
                'type' => 'reservation',
                'stock_change' => 0,
                'reserved_change' => 6,
                'stock_before' => 10,
                'stock_after' => 10,
                'reserved_before' => 0,
                'reserved_after' => 6,
            ]
        );

        /*
        |--------------------------------------------------------------------------
        | Verify Rejected Damage Adjustment
        |--------------------------------------------------------------------------
        */

        $this->assertArrayNotHasKey(
            'movement_id',
            $adminWorker
        );

        $this->assertDatabaseMissing(
            'inventory_movements',
            [
                'product_variant_id' => $variant->id,
                'type' => 'damage',
                'performed_by' => $admin->id,
            ]
        );

        $this->assertDatabaseMissing(
            'inventory_movements',
            [
                'idempotency_key' =>
                    'admin-adjustment:' . $operationId,
            ]
        );

    } else {

        /*
        |--------------------------------------------------------------------------
        | Outcome B: Administrator Adjustment Succeeded
        |--------------------------------------------------------------------------
        */

        $this->assertTrue(
            $adminWorker['success'],
            json_encode($adminWorker)
        );

        $this->assertSame(
            'adjust_stock',
            $adminWorker['action']
        );

        /*
        |--------------------------------------------------------------------------
        | Verify Adjusted Inventory
        |--------------------------------------------------------------------------
        */

        $this->assertSame(
            5,
            (int) $variant->stock
        );

        $this->assertSame(
            0,
            (int) $variant->reserved_stock
        );

        $this->assertSame(
            5,
            (int) $variant->available_stock
        );

        /*
        |--------------------------------------------------------------------------
        | Verify Customer Checkout Was Rejected
        |--------------------------------------------------------------------------
        */

        $this->assertArrayHasKey(
            'cart',
            $customerWorker['errors']
        );

        $this->assertArrayNotHasKey(
            'order_id',
            $customerWorker
        );

        $this->assertSame(
            $initialOrderCount,
            Order::query()->count()
        );

        $this->assertDatabaseMissing(
            'orders',
            [
                'user_id' => $customer['customer']->id,
            ]
        );

        /*
        |--------------------------------------------------------------------------
        | Verify No Reservation Was Created
        |--------------------------------------------------------------------------
        */

        $this->assertSame(
            0,
            InventoryReservation::query()
                ->where(
                    'product_variant_id',
                    $variant->id
                )
                ->count()
        );

        $this->assertDatabaseMissing(
            'inventory_movements',
            [
                'product_variant_id' => $variant->id,
                'type' => 'reservation',
            ]
        );

        /*
        |--------------------------------------------------------------------------
        | Verify Successful Damage Movement
        |--------------------------------------------------------------------------
        */

        $this->assertDatabaseHas(
            'inventory_movements',
            [
                'id' => $adminWorker['movement_id'],

                'product_variant_id' => $variant->id,

                'type' => 'damage',

                'stock_change' => -5,

                'reserved_change' => 0,

                'stock_before' => 10,

                'stock_after' => 5,

                'reserved_before' => 0,

                'reserved_after' => 0,

                'performed_by' => $admin->id,

                'idempotency_key' =>
                    'admin-adjustment:' . $operationId,
            ]
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Verify Universal Inventory Invariants
    |--------------------------------------------------------------------------
    */

    $this->assertGreaterThanOrEqual(
        0,
        (int) $variant->stock
    );

    $this->assertGreaterThanOrEqual(
        0,
        (int) $variant->reserved_stock
    );

    $this->assertLessThanOrEqual(
        (int) $variant->stock,
        (int) $variant->reserved_stock
    );

    $this->assertSame(
        (int) $variant->stock
            - (int) $variant->reserved_stock,
        (int) $variant->available_stock
    );

    /*
    |--------------------------------------------------------------------------
    | Reconcile Active Reservation Quantities
    |--------------------------------------------------------------------------
    */

    $activeReservedQuantity = InventoryReservation::query()
        ->where('product_variant_id', $variant->id)
        ->where('status', 'active')
        ->sum('quantity');

    $this->assertSame(
        (int) $variant->reserved_stock,
        (int) $activeReservedQuantity
    );

    /*
    |--------------------------------------------------------------------------
    | Verify Exactly One New Inventory Movement
    |--------------------------------------------------------------------------
    */

    $this->assertSame(
        $initialMovementCount + 1,
        InventoryMovement::query()
            ->where(
                'product_variant_id',
                $variant->id
            )
            ->count()
    );

    /*
    |--------------------------------------------------------------------------
    | Verify Low Stock Status
    |--------------------------------------------------------------------------
    */

    $this->assertSame(
        'low_stock',
        $variant->inventory_status
    );

    /*
    |--------------------------------------------------------------------------
    | Verify Shopping Bag Remains Intact
    |--------------------------------------------------------------------------
    */

    $this->assertDatabaseHas(
        'cart_items',
        [
            'cart_id' => $customer['cart']->id,
            'product_variant_id' => $variant->id,
            'quantity' => 6,
        ]
    );

    /*
    |--------------------------------------------------------------------------
    | Verify Coordinator Transaction Cleanup
    |--------------------------------------------------------------------------
    */

    $this->assertSame(
        0,
        DB::connection()->transactionLevel()
    );
}


/*
|--------------------------------------------------------------------------
| Test 8: Concurrent Damage And Loss Adjustments
|--------------------------------------------------------------------------
*/

public function test_concurrent_damage_and_loss_adjustments_preserve_inventory_integrity(): void
{
    $variant = $this->createInventoryFixture();

    $adminA = $this->createAdministrator();

    $adminB = $this->createAdministrator();

    $damageOperationId = (string) Str::uuid();

    $lossOperationId = (string) Str::uuid();

    $initialMovementCount = InventoryMovement::query()
        ->where('product_variant_id', $variant->id)
        ->count();

    /*
    |--------------------------------------------------------------------------
    | Execute Concurrent Inventory Reductions
    |--------------------------------------------------------------------------
    */

    $runner = new ConcurrentInventoryRunner();

    $results = $runner->run(
        [
            $this->adjustmentOperation(
                $variant,
                $adminA,
                'damage',
                -3,
                $damageOperationId
            ),

            $this->adjustmentOperation(
                $variant,
                $adminB,
                'loss',
                -4,
                $lossOperationId
            ),
        ],
        lockedVariantId: $variant->id
    );

    $damageWorker = $results['worker_1'];

    $lossWorker = $results['worker_2'];

    /*
    |--------------------------------------------------------------------------
    | Verify Both Operations Succeeded
    |--------------------------------------------------------------------------
    */

    $this->assertTrue(
        $damageWorker['success'],
        json_encode($damageWorker)
    );

    $this->assertTrue(
        $lossWorker['success'],
        json_encode($lossWorker)
    );

    $this->assertSame(
        0,
        $damageWorker['exit_code']
    );

    $this->assertSame(
        0,
        $lossWorker['exit_code']
    );

    /*
    |--------------------------------------------------------------------------
    | Verify Independent Workers
    |--------------------------------------------------------------------------
    */

    $this->assertNotSame(
        $damageWorker['process_id'],
        $lossWorker['process_id']
    );

    $this->assertNotSame(
        $damageWorker['connection_id'],
        $lossWorker['connection_id']
    );

    /*
    |--------------------------------------------------------------------------
    | Verify Overlapping Operation Windows
    |--------------------------------------------------------------------------
    */

    $this->assertNotNull(
        $damageWorker['started_at']
    );

    $this->assertNotNull(
        $lossWorker['started_at']
    );

    $this->assertLessThan(
        $lossWorker['finished_at'],
        $damageWorker['started_at']
    );

    $this->assertLessThan(
        $damageWorker['finished_at'],
        $lossWorker['started_at']
    );

    $this->assertNotSame(
        $damageWorker['movement_id'],
        $lossWorker['movement_id']
    );

    /*
    |--------------------------------------------------------------------------
    | Verify Final Inventory Balances
    |--------------------------------------------------------------------------
    */

    $variant->refresh();

    $this->assertSame(
        3,
        (int) $variant->stock
    );

    $this->assertSame(
        0,
        (int) $variant->reserved_stock
    );

    $this->assertSame(
        3,
        (int) $variant->available_stock
    );

    $this->assertSame(
        'low_stock',
        $variant->inventory_status
    );

    /*
    |--------------------------------------------------------------------------
    | Verify Both Inventory Movements Were Created
    |--------------------------------------------------------------------------
    */

    $this->assertSame(
        $initialMovementCount + 2,
        InventoryMovement::query()
            ->where('product_variant_id', $variant->id)
            ->count()
    );

    $movements = InventoryMovement::query()
        ->where('product_variant_id', $variant->id)
        ->whereIn('type', [
            'damage',
            'loss',
        ])
        ->orderBy('id')
        ->get();

    $this->assertCount(
        2,
        $movements
    );

    $this->assertSame(
        -7,
        (int) $movements->sum('stock_change')
    );

    $this->assertSame(
        0,
        (int) $movements->sum('reserved_change')
    );

    /*
    |--------------------------------------------------------------------------
    | Verify Continuous Inventory Audit Trail
    |--------------------------------------------------------------------------
    */

    $firstMovement = $movements->first();

    $secondMovement = $movements->last();

    $this->assertSame(
        10,
        (int) $firstMovement->stock_before
    );

    $this->assertSame(
        (int) $firstMovement->stock_after,
        (int) $secondMovement->stock_before
    );

    $this->assertSame(
        3,
        (int) $secondMovement->stock_after
    );

    foreach ($movements as $movement) {

        $this->assertSame(
            (int) $movement->stock_before
                + (int) $movement->stock_change,
            (int) $movement->stock_after
        );

        $this->assertGreaterThanOrEqual(
            0,
            (int) $movement->stock_after
        );

        $this->assertSame(
            0,
            (int) $movement->reserved_before
        );

        $this->assertSame(
            0,
            (int) $movement->reserved_after
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Verify Damage Adjustment Audit Record
    |--------------------------------------------------------------------------
    */

    $this->assertDatabaseHas(
        'inventory_movements',
        [
            'id' => $damageWorker['movement_id'],

            'product_variant_id' => $variant->id,

            'type' => 'damage',

            'stock_change' => -3,

            'reserved_change' => 0,

            'performed_by' => $adminA->id,

            'idempotency_key' =>
                'admin-adjustment:' . $damageOperationId,
        ]
    );

    /*
    |--------------------------------------------------------------------------
    | Verify Loss Adjustment Audit Record
    |--------------------------------------------------------------------------
    */

    $this->assertDatabaseHas(
        'inventory_movements',
        [
            'id' => $lossWorker['movement_id'],

            'product_variant_id' => $variant->id,

            'type' => 'loss',

            'stock_change' => -4,

            'reserved_change' => 0,

            'performed_by' => $adminB->id,

            'idempotency_key' =>
                'admin-adjustment:' . $lossOperationId,
        ]
    );

    /*
    |--------------------------------------------------------------------------
    | Verify Transaction Cleanup
    |--------------------------------------------------------------------------
    */

    $this->assertSame(
        0,
        DB::connection()->transactionLevel()
    );
}

/*
|--------------------------------------------------------------------------
| Test 9: Cross-Administrator Operation ID Protection
|--------------------------------------------------------------------------
*/

public function test_concurrent_administrators_cannot_reuse_same_operation_identifier(): void
{
    $variant = $this->createInventoryFixture();

    $adminA = $this->createAdministrator();

    $adminB = $this->createAdministrator();

    $operationId = (string) Str::uuid();

    $this->assertNotSame(
        $adminA->id,
        $adminB->id
    );

    $initialMovementCount = InventoryMovement::query()
        ->where('product_variant_id', $variant->id)
        ->count();

    /*
    |--------------------------------------------------------------------------
    | Execute Identical Operations From Different Administrators
    |--------------------------------------------------------------------------
    */

    $runner = new ConcurrentInventoryRunner();

    $results = $runner->run(
        [
            $this->adjustmentOperation(
                $variant,
                $adminA,
                'restock',
                20,
                $operationId
            ),

            $this->adjustmentOperation(
                $variant,
                $adminB,
                'restock',
                20,
                $operationId
            ),
        ],
        lockedVariantId: $variant->id
    );

    $workerA = $results['worker_1'];

    $workerB = $results['worker_2'];

    /*
    |--------------------------------------------------------------------------
    | Verify Independent Workers
    |--------------------------------------------------------------------------
    */

    $this->assertNotSame(
        $workerA['process_id'],
        $workerB['process_id']
    );

    $this->assertNotSame(
        $workerA['connection_id'],
        $workerB['connection_id']
    );

    /*
    |--------------------------------------------------------------------------
    | Verify Overlapping Operation Windows
    |--------------------------------------------------------------------------
    */

    $this->assertNotNull(
        $workerA['started_at']
    );

    $this->assertNotNull(
        $workerB['started_at']
    );

    $this->assertLessThan(
        $workerB['finished_at'],
        $workerA['started_at']
    );

    $this->assertLessThan(
        $workerA['finished_at'],
        $workerB['started_at']
    );

    /*
    |--------------------------------------------------------------------------
    | Verify Exactly One Successful Operation
    |--------------------------------------------------------------------------
    */

    $successfulWorkers = array_values(
        array_filter(
            $results,
            fn (array $result): bool =>
                $result['success'] === true
        )
    );

    $failedWorkers = array_values(
        array_filter(
            $results,
            fn (array $result): bool =>
                $result['success'] === false
        )
    );

    $this->assertCount(
        1,
        $successfulWorkers,
        json_encode($results)
    );

    $this->assertCount(
        1,
        $failedWorkers,
        json_encode($results)
    );

    $successfulWorker = $successfulWorkers[0];

    $failedWorker = $failedWorkers[0];

    /*
    |--------------------------------------------------------------------------
    | Verify Successful Operation
    |--------------------------------------------------------------------------
    */

    $this->assertSame(
        0,
        $successfulWorker['exit_code']
    );

    $this->assertSame(
        10,
        $successfulWorker['stock_before']
    );

    $this->assertSame(
        30,
        $successfulWorker['stock_after']
    );

    /*
    |--------------------------------------------------------------------------
    | Verify Rejected Cross-Administrator Operation
    |--------------------------------------------------------------------------
    */

    $this->assertSame(
        2,
        $failedWorker['exit_code']
    );

    $this->assertSame(
        'validation',
        $failedWorker['error_type']
    );

    $this->assertNotEmpty(
        $failedWorker['errors']
    );

    $this->assertStringContainsString(
        'This operation identifier has already been used.',
        json_encode($failedWorker['errors'])
    );

    $this->assertArrayNotHasKey(
        'movement_id',
        $failedWorker
    );

    /*
    |--------------------------------------------------------------------------
    | Identify Winning And Losing Administrators
    |--------------------------------------------------------------------------
    */

    $winningAdmin =
        $successfulWorker['worker_id'] === 'worker_1'
            ? $adminA
            : $adminB;

    $losingAdmin =
        $failedWorker['worker_id'] === 'worker_1'
            ? $adminA
            : $adminB;

    $this->assertNotSame(
        $winningAdmin->id,
        $losingAdmin->id
    );

    /*
    |--------------------------------------------------------------------------
    | Verify Final Inventory Balances
    |--------------------------------------------------------------------------
    */

    $variant->refresh();

    $this->assertSame(
        30,
        (int) $variant->stock
    );

    $this->assertSame(
        0,
        (int) $variant->reserved_stock
    );

    $this->assertSame(
        30,
        (int) $variant->available_stock
    );

    $this->assertSame(
        'in_stock',
        $variant->inventory_status
    );

    /*
    |--------------------------------------------------------------------------
    | Verify Only One Movement Was Created
    |--------------------------------------------------------------------------
    */

    $this->assertSame(
        $initialMovementCount + 1,
        InventoryMovement::query()
            ->where(
                'product_variant_id',
                $variant->id
            )
            ->count()
    );

    $movements = InventoryMovement::query()
        ->where('product_variant_id', $variant->id)
        ->where('type', 'restock')
        ->get();

    $this->assertCount(
        1,
        $movements
    );

    $movement = $movements->first();

    /*
    |--------------------------------------------------------------------------
    | Verify Movement Integrity
    |--------------------------------------------------------------------------
    */

    $this->assertSame(
        $successfulWorker['movement_id'],
        $movement->id
    );

    $this->assertSame(
        20,
        (int) $movement->stock_change
    );

    $this->assertSame(
        10,
        (int) $movement->stock_before
    );

    $this->assertSame(
        30,
        (int) $movement->stock_after
    );

    $this->assertSame(
        0,
        (int) $movement->reserved_change
    );

    $this->assertSame(
        'admin-adjustment:' . $operationId,
        $movement->idempotency_key
    );

    /*
    |--------------------------------------------------------------------------
    | Verify Correct Administrator Attribution
    |--------------------------------------------------------------------------
    */

    $this->assertSame(
        (int) $winningAdmin->id,
        (int) $movement->performed_by
    );

    $this->assertDatabaseHas(
        'inventory_movements',
        [
            'id' => $movement->id,

            'product_variant_id' => $variant->id,

            'type' => 'restock',

            'stock_change' => 20,

            'performed_by' => $winningAdmin->id,

            'idempotency_key' =>
                'admin-adjustment:' . $operationId,
        ]
    );

    /*
    |--------------------------------------------------------------------------
    | Verify Losing Administrator Has No Movement
    |--------------------------------------------------------------------------
    */

    $this->assertDatabaseMissing(
        'inventory_movements',
        [
            'product_variant_id' => $variant->id,

            'type' => 'restock',

            'performed_by' => $losingAdmin->id,
        ]
    );

    /*
    |--------------------------------------------------------------------------
    | Verify Global Operation ID Uniqueness
    |--------------------------------------------------------------------------
    */

    $this->assertSame(
        1,
        InventoryMovement::query()
            ->where(
                'idempotency_key',
                'admin-adjustment:' . $operationId
            )
            ->count()
    );

    /*
    |--------------------------------------------------------------------------
    | Verify Transaction Cleanup
    |--------------------------------------------------------------------------
    */

    $this->assertSame(
        0,
        DB::connection()->transactionLevel()
    );
}



/*
|--------------------------------------------------------------------------
| Controlled Customer-First Execution
|--------------------------------------------------------------------------
*/

public function test_controlled_customer_first_prevents_invalid_admin_adjustment(): void
{
    config([
        'checkout.reservation_minutes' => 30,
        'checkout.currency' => 'NGN',
    ]);

    $this->seed(StoreSettingsSeeder::class);

    $this->seed(ShippingSeeder::class);

    $variant = $this->createInventoryFixture();

    $admin = $this->createAdministrator();

    $customerFixture = $this->createCustomerCheckoutFixture(
        $variant,
        6
    );

    $operationId = (string) Str::uuid();

    $initialMovementCount = InventoryMovement::query()
        ->where('product_variant_id', $variant->id)
        ->count();

    /*
    |--------------------------------------------------------------------------
    | Prioritize Customer Checkout
    |--------------------------------------------------------------------------
    */

    $runner = new ConcurrentInventoryRunner();

    $results = $runner->runControlled(

        firstOperation: $customerFixture['operation'],

        secondOperation: $this->adjustmentOperation(
            $variant,
            $admin,
            'damage',
            -5,
            $operationId
        )
    );

    $customerResult = $results['worker_1'];

    $adminResult = $results['worker_2'];

    /*
    |--------------------------------------------------------------------------
    | Verify Independent Worker Processes
    |--------------------------------------------------------------------------
    */

    $this->assertNotSame(
        $customerResult['process_id'],
        $adminResult['process_id']
    );

    $this->assertNotSame(
        $customerResult['connection_id'],
        $adminResult['connection_id']
    );

    $this->assertTrue(
        $customerResult['controlled_execution']
    );

    $this->assertTrue(
        $adminResult['controlled_execution']
    );

    /*
    |--------------------------------------------------------------------------
    | Verify Controlled Execution Order
    |--------------------------------------------------------------------------
    */

    $this->assertLessThanOrEqual(
        $adminResult['started_at'],
        $customerResult['operation_completed_at']
    );

    $this->assertLessThanOrEqual(
        $customerResult['commit_authorized_at'],
        $adminResult['started_at']
    );

    $this->assertLessThanOrEqual(
        $customerResult['finished_at'],
        $customerResult['commit_authorized_at']
    );

    /*
    |--------------------------------------------------------------------------
    | Verify Customer Success
    |--------------------------------------------------------------------------
    */

    $this->assertTrue(
        $customerResult['success'],
        json_encode($customerResult)
    );

    $this->assertSame(
        0,
        $customerResult['exit_code']
    );

    $this->assertSame(
        OrderStatus::AwaitingPayment->value,
        $customerResult['order_status']
    );

    $this->assertSame(
        PaymentStatus::Unpaid->value,
        $customerResult['payment_status']
    );

    $this->assertSame(
        6,
        $customerResult['reserved_quantity']
    );

    $this->assertSame(
        1,
        $customerResult['reservation_count']
    );

    /*
    |--------------------------------------------------------------------------
    | Verify Administrator Rejection
    |--------------------------------------------------------------------------
    */

    $this->assertFalse(
        $adminResult['success'],
        json_encode($adminResult)
    );

    $this->assertSame(
        'validation',
        $adminResult['error_type']
    );

    $this->assertSame(
        2,
        $adminResult['exit_code']
    );

    $this->assertArrayNotHasKey(
        'movement_id',
        $adminResult
    );

    /*
    |--------------------------------------------------------------------------
    | Verify Final Inventory Balances
    |--------------------------------------------------------------------------
    */

    $variant->refresh();

    $this->assertSame(
        10,
        (int) $variant->stock
    );

    $this->assertSame(
        6,
        (int) $variant->reserved_stock
    );

    $this->assertSame(
        4,
        (int) $variant->available_stock
    );

    $this->assertSame(
        'low_stock',
        $variant->inventory_status
    );

    /*
    |--------------------------------------------------------------------------
    | Verify Persisted Order
    |--------------------------------------------------------------------------
    */

    $this->assertSame(
        1,
        Order::query()->count()
    );

    $order = Order::query()->findOrFail(
        $customerResult['order_id']
    );

    $this->assertSame(
        $customerFixture['customer']->id,
        $order->user_id
    );

    $this->assertSame(
        OrderStatus::AwaitingPayment,
        $order->status
    );

    $this->assertSame(
        PaymentStatus::Unpaid,
        $order->payment_status
    );

    $this->assertSame(
        0,
        (int) $order->paid_minor
    );

    $this->assertSame(
        1,
        $order->items()->count()
    );

    $this->assertSame(
        6,
        (int) $order->items()->firstOrFail()->quantity
    );

    /*
    |--------------------------------------------------------------------------
    | Verify Inventory Reservation
    |--------------------------------------------------------------------------
    */

    $this->assertSame(
        1,
        InventoryReservation::query()->count()
    );

    $reservation = $order->inventoryReservations()
        ->firstOrFail();

    $this->assertSame(
        $variant->id,
        $reservation->product_variant_id
    );

    $this->assertSame(
        6,
        (int) $reservation->quantity
    );

    /*
    |--------------------------------------------------------------------------
    | Verify Inventory Movement Audit Trail
    |--------------------------------------------------------------------------
    */

    $this->assertSame(
        $initialMovementCount + 1,

        InventoryMovement::query()
            ->where('product_variant_id', $variant->id)
            ->count()
    );

    $movement = InventoryMovement::query()
        ->where('product_variant_id', $variant->id)
        ->where('type', 'reservation')
        ->sole();

    $this->assertSame(
        0,
        (int) $movement->stock_change
    );

    $this->assertSame(
        6,
        (int) $movement->reserved_change
    );

    $this->assertSame(
        10,
        (int) $movement->stock_before
    );

    $this->assertSame(
        10,
        (int) $movement->stock_after
    );

    $this->assertSame(
        0,
        (int) $movement->reserved_before
    );

    $this->assertSame(
        6,
        (int) $movement->reserved_after
    );

    /*
    |--------------------------------------------------------------------------
    | Verify Rejected Adjustment Was Not Recorded
    |--------------------------------------------------------------------------
    */

    $this->assertDatabaseMissing(
        'inventory_movements',
        [
            'idempotency_key' =>
                'admin-adjustment:' . $operationId,
        ]
    );

    $this->assertDatabaseMissing(
        'inventory_movements',
        [
            'product_variant_id' => $variant->id,
            'type' => 'damage',
        ]
    );

    /*
    |--------------------------------------------------------------------------
    | Verify Customer Cart Remains Unchanged
    |--------------------------------------------------------------------------
    */

    $this->assertSame(
        6,

        (int) $customerFixture['cart_item']
            ->refresh()
            ->quantity
    );

    /*
    |--------------------------------------------------------------------------
    | Verify Transaction Cleanup
    |--------------------------------------------------------------------------
    */

    $this->assertSame(
        0,
        DB::connection()->transactionLevel()
    );
}


/*
|--------------------------------------------------------------------------
| Controlled Administrator-First Execution
|--------------------------------------------------------------------------
*/

public function test_controlled_admin_first_prevents_invalid_customer_checkout(): void
{
    config([
        'checkout.reservation_minutes' => 30,
        'checkout.currency' => 'NGN',
    ]);

    $this->seed(StoreSettingsSeeder::class);

    $this->seed(ShippingSeeder::class);

    $variant = $this->createInventoryFixture();

    $admin = $this->createAdministrator();

    $customerFixture = $this->createCustomerCheckoutFixture(
        $variant,
        6
    );

    $operationId = (string) Str::uuid();

    $initialMovementCount = InventoryMovement::query()
        ->where('product_variant_id', $variant->id)
        ->count();

    /*
    |--------------------------------------------------------------------------
    | Prioritize Administrator Adjustment
    |--------------------------------------------------------------------------
    */

    $runner = new ConcurrentInventoryRunner();

    $results = $runner->runControlled(

        firstOperation: $this->adjustmentOperation(
            $variant,
            $admin,
            'damage',
            -5,
            $operationId
        ),

        secondOperation: $customerFixture['operation']
    );

    $adminResult = $results['worker_1'];

    $customerResult = $results['worker_2'];

    /*
    |--------------------------------------------------------------------------
    | Verify Independent Worker Processes
    |--------------------------------------------------------------------------
    */

    $this->assertNotSame(
        $adminResult['process_id'],
        $customerResult['process_id']
    );

    $this->assertNotSame(
        $adminResult['connection_id'],
        $customerResult['connection_id']
    );

    $this->assertTrue(
        $adminResult['controlled_execution']
    );

    $this->assertTrue(
        $customerResult['controlled_execution']
    );

    /*
    |--------------------------------------------------------------------------
    | Verify Controlled Execution Order
    |--------------------------------------------------------------------------
    */

    $this->assertLessThanOrEqual(
        $customerResult['started_at'],
        $adminResult['operation_completed_at']
    );

    $this->assertLessThanOrEqual(
        $adminResult['commit_authorized_at'],
        $customerResult['started_at']
    );

    $this->assertLessThanOrEqual(
        $adminResult['finished_at'],
        $adminResult['commit_authorized_at']
    );

    /*
    |--------------------------------------------------------------------------
    | Verify Administrator Success
    |--------------------------------------------------------------------------
    */

    $this->assertTrue(
        $adminResult['success'],
        json_encode($adminResult)
    );

    $this->assertSame(
        0,
        $adminResult['exit_code']
    );

    $this->assertArrayHasKey(
        'movement_id',
        $adminResult
    );

    $this->assertSame(
        10,
        $adminResult['stock_before']
    );

    $this->assertSame(
        5,
        $adminResult['stock_after']
    );

    $this->assertSame(
        0,
        $adminResult['reserved_before']
    );

    $this->assertSame(
        0,
        $adminResult['reserved_after']
    );

    /*
    |--------------------------------------------------------------------------
    | Verify Customer Checkout Rejection
    |--------------------------------------------------------------------------
    */

    $this->assertFalse(
        $customerResult['success'],
        json_encode($customerResult)
    );

    $this->assertSame(
        'validation',
        $customerResult['error_type']
    );

    $this->assertSame(
        2,
        $customerResult['exit_code']
    );

    $this->assertArrayHasKey(
        'cart',
        $customerResult['errors']
    );

    $this->assertArrayNotHasKey(
        'order_id',
        $customerResult
    );

    /*
    |--------------------------------------------------------------------------
    | Verify Final Inventory Balances
    |--------------------------------------------------------------------------
    */

    $variant->refresh();

    $this->assertSame(
        5,
        (int) $variant->stock
    );

    $this->assertSame(
        0,
        (int) $variant->reserved_stock
    );

    $this->assertSame(
        5,
        (int) $variant->available_stock
    );

    $this->assertSame(
        'low_stock',
        $variant->inventory_status
    );

    /*
    |--------------------------------------------------------------------------
    | Verify No Order Was Created
    |--------------------------------------------------------------------------
    */

    $this->assertSame(
        0,
        Order::query()->count()
    );

    $this->assertSame(
        0,
        OrderItem::query()->count()
    );

    $this->assertDatabaseMissing(
        'orders',
        [
            'user_id' =>
                $customerFixture['customer']->id,
        ]
    );

    /*
    |--------------------------------------------------------------------------
    | Verify No Inventory Reservation Was Created
    |--------------------------------------------------------------------------
    */

    $this->assertSame(
        0,
        InventoryReservation::query()->count()
    );

    $this->assertDatabaseMissing(
        'inventory_reservations',
        [
            'product_variant_id' => $variant->id,
        ]
    );

    /*
    |--------------------------------------------------------------------------
    | Verify Inventory Movement Count
    |--------------------------------------------------------------------------
    */

    $this->assertSame(
        $initialMovementCount + 1,

        InventoryMovement::query()
            ->where('product_variant_id', $variant->id)
            ->count()
    );

    /*
    |--------------------------------------------------------------------------
    | Verify Administrator Damage Movement
    |--------------------------------------------------------------------------
    */

    $movement = InventoryMovement::query()
        ->where('product_variant_id', $variant->id)
        ->where('type', 'damage')
        ->sole();

    $this->assertSame(
        $adminResult['movement_id'],
        $movement->id
    );

    $this->assertSame(
        $admin->id,
        $movement->performed_by
    );

    $this->assertSame(
        'admin-adjustment:' . $operationId,
        $movement->idempotency_key
    );

    $this->assertSame(
        -5,
        (int) $movement->stock_change
    );

    $this->assertSame(
        0,
        (int) $movement->reserved_change
    );

    $this->assertSame(
        10,
        (int) $movement->stock_before
    );

    $this->assertSame(
        5,
        (int) $movement->stock_after
    );

    $this->assertSame(
        0,
        (int) $movement->reserved_before
    );

    $this->assertSame(
        0,
        (int) $movement->reserved_after
    );

    /*
    |--------------------------------------------------------------------------
    | Verify Failed Checkout Produced No Movement
    |--------------------------------------------------------------------------
    */

    $this->assertDatabaseMissing(
        'inventory_movements',
        [
            'product_variant_id' => $variant->id,
            'type' => 'reservation',
        ]
    );

    /*
    |--------------------------------------------------------------------------
    | Verify Customer Cart Remains Unchanged
    |--------------------------------------------------------------------------
    */

    $this->assertSame(
        6,

        (int) $customerFixture['cart_item']
            ->refresh()
            ->quantity
    );

    /*
    |--------------------------------------------------------------------------
    | Verify Inventory Reconciliation
    |--------------------------------------------------------------------------
    */

    $this->assertSame(
        (int) $variant->stock
            - (int) $variant->reserved_stock,

        (int) $variant->available_stock
    );

    $this->assertSame(
        (int) $variant->reserved_stock,

        (int) InventoryReservation::query()
            ->where('product_variant_id', $variant->id)
            ->sum('quantity')
    );

    /*
    |--------------------------------------------------------------------------
    | Verify Transaction Cleanup
    |--------------------------------------------------------------------------
    */

    $this->assertSame(
        0,
        DB::connection()->transactionLevel()
    );
}


/*
|--------------------------------------------------------------------------
| Concurrent Cross-Variant Operation Identifier Protection
|--------------------------------------------------------------------------
*/

public function test_concurrent_cross_variant_adjustments_cannot_reuse_operation_identifier(): void
{
    $firstVariant = $this->createInventoryFixture();

    $secondVariant = ProductVariant::query()
        ->where('sku', 'VTB-TEE-BLK-S')
        ->firstOrFail();

    app(InventoryService::class)
        ->recordOpeningBalance($secondVariant);

    $secondVariant->refresh();

    /*
    |--------------------------------------------------------------------------
    | Verify Independent Product Variants
    |--------------------------------------------------------------------------
    */

    $this->assertNotSame(
        $firstVariant->id,
        $secondVariant->id
    );

    $this->assertSame(
        10,
        (int) $firstVariant->stock
    );

    $this->assertSame(
        10,
        (int) $secondVariant->stock
    );

    $this->assertSame(
        0,
        (int) $firstVariant->reserved_stock
    );

    $this->assertSame(
        0,
        (int) $secondVariant->reserved_stock
    );

    /*
    |--------------------------------------------------------------------------
    | Create Independent Administrators
    |--------------------------------------------------------------------------
    */

    $firstAdmin = $this->createAdministrator();

    $secondAdmin = $this->createAdministrator();

    $this->assertNotSame(
        $firstAdmin->id,
        $secondAdmin->id
    );

    /*
    |--------------------------------------------------------------------------
    | Generate Shared Operation Identifier
    |--------------------------------------------------------------------------
    */

    $operationId = (string) Str::uuid();

    $idempotencyKey = 'admin-adjustment:' . $operationId;

    $variantIds = [
        $firstVariant->id,
        $secondVariant->id,
    ];

    $initialMovementCount = InventoryMovement::query()
        ->whereIn('product_variant_id', $variantIds)
        ->count();

    $this->assertDatabaseMissing(
        'inventory_movements',
        [
            'idempotency_key' => $idempotencyKey,
        ]
    );

    /*
    |--------------------------------------------------------------------------
    | Execute Concurrent Cross-Variant Adjustments
    |--------------------------------------------------------------------------
    */

    $runner = new ConcurrentInventoryRunner();

    $results = $runner->run([
        $this->adjustmentOperation(
            $firstVariant,
            $firstAdmin,
            'restock',
            20,
            $operationId
        ),

        $this->adjustmentOperation(
            $secondVariant,
            $secondAdmin,
            'restock',
            30,
            $operationId
        ),
    ]);

    $firstResult = $results['worker_1'];

    $secondResult = $results['worker_2'];

    /*
    |--------------------------------------------------------------------------
    | Verify Independent Worker Processes
    |--------------------------------------------------------------------------
    */

    $this->assertNotSame(
        $firstResult['process_id'],
        $secondResult['process_id']
    );

    $this->assertNotSame(
        $firstResult['connection_id'],
        $secondResult['connection_id']
    );

    /*
    |--------------------------------------------------------------------------
    | Verify Exactly One Successful Operation
    |--------------------------------------------------------------------------
    */

    $successfulResults = array_filter(
        $results,
        fn (array $result): bool =>
            $result['success'] === true
    );

    $failedResults = array_filter(
        $results,
        fn (array $result): bool =>
            $result['success'] === false
    );

    $this->assertCount(
        1,
        $successfulResults,
        json_encode($results)
    );

    $this->assertCount(
        1,
        $failedResults,
        json_encode($results)
    );

    $successfulResult = array_values(
        $successfulResults
    )[0];

    $failedResult = array_values(
        $failedResults
    )[0];

    /*
    |--------------------------------------------------------------------------
    | Verify Successful Worker Response
    |--------------------------------------------------------------------------
    */

    $this->assertSame(
        0,
        $successfulResult['exit_code']
    );

    $this->assertArrayHasKey(
        'movement_id',
        $successfulResult
    );

    /*
    |--------------------------------------------------------------------------
    | Verify Rejected Worker Response
    |--------------------------------------------------------------------------
    */

    $this->assertSame(
        'validation',
        $failedResult['error_type'],
        json_encode($failedResult)
    );

    $this->assertSame(
        2,
        $failedResult['exit_code']
    );

    $this->assertStringContainsString(
        'This operation identifier has already been used.',
        json_encode($failedResult['errors'])
    );

    $this->assertArrayNotHasKey(
        'movement_id',
        $failedResult
    );

    /*
    |--------------------------------------------------------------------------
    | Determine Winning Operation
    |--------------------------------------------------------------------------
    */

    $firstWorkerWon =
        $successfulResult['worker_id'] === 'worker_1';

    $winningVariant = $firstWorkerWon
        ? $firstVariant
        : $secondVariant;

    $losingVariant = $firstWorkerWon
        ? $secondVariant
        : $firstVariant;

    $winningAdmin = $firstWorkerWon
        ? $firstAdmin
        : $secondAdmin;

    $losingAdmin = $firstWorkerWon
        ? $secondAdmin
        : $firstAdmin;

    $expectedQuantityChange = $firstWorkerWon
        ? 20
        : 30;

    $expectedStock = 10 + $expectedQuantityChange;

    /*
    |--------------------------------------------------------------------------
    | Verify Final Inventory Balances
    |--------------------------------------------------------------------------
    */

    $firstVariant->refresh();

    $secondVariant->refresh();

    $this->assertSame(
        $expectedStock,
        (int) $winningVariant->stock
    );

    $this->assertSame(
        10,
        (int) $losingVariant->stock
    );

    $this->assertSame(
        0,
        (int) $winningVariant->reserved_stock
    );

    $this->assertSame(
        0,
        (int) $losingVariant->reserved_stock
    );

    $this->assertSame(
        $expectedStock,
        (int) $winningVariant->available_stock
    );

    $this->assertSame(
        10,
        (int) $losingVariant->available_stock
    );

    $this->assertSame(
        'in_stock',
        $winningVariant->inventory_status
    );

    $this->assertSame(
        'in_stock',
        $losingVariant->inventory_status
    );

    /*
    |--------------------------------------------------------------------------
    | Verify Global Operation Identifier Uniqueness
    |--------------------------------------------------------------------------
    */

    $this->assertSame(
        1,
        InventoryMovement::query()
            ->where('idempotency_key', $idempotencyKey)
            ->count()
    );

    $movement = InventoryMovement::query()
        ->where('idempotency_key', $idempotencyKey)
        ->sole();

    /*
    |--------------------------------------------------------------------------
    | Verify Winning Movement Audit Trail
    |--------------------------------------------------------------------------
    */

    $this->assertSame(
        $successfulResult['movement_id'],
        $movement->id
    );

    $this->assertSame(
        $winningVariant->id,
        $movement->product_variant_id
    );

    $this->assertSame(
        $winningAdmin->id,
        $movement->performed_by
    );

    $this->assertSame(
        'restock',
        $movement->type->value
    );

    $this->assertSame(
        $expectedQuantityChange,
        (int) $movement->stock_change
    );

    $this->assertSame(
        10,
        (int) $movement->stock_before
    );

    $this->assertSame(
        $expectedStock,
        (int) $movement->stock_after
    );

    $this->assertSame(
        0,
        (int) $movement->reserved_change
    );

    $this->assertSame(
        0,
        (int) $movement->reserved_before
    );

    $this->assertSame(
        0,
        (int) $movement->reserved_after
    );

    /*
    |--------------------------------------------------------------------------
    | Verify No Movement For Rejected Operation
    |--------------------------------------------------------------------------
    */

    $this->assertDatabaseMissing(
        'inventory_movements',
        [
            'product_variant_id' => $losingVariant->id,
            'type' => 'restock',
        ]
    );

    $this->assertDatabaseMissing(
        'inventory_movements',
        [
            'performed_by' => $losingAdmin->id,
            'idempotency_key' => $idempotencyKey,
        ]
    );

    $this->assertSame(
        $initialMovementCount + 1,
        InventoryMovement::query()
            ->whereIn('product_variant_id', $variantIds)
            ->count()
    );

    /*
    |--------------------------------------------------------------------------
    | Verify Combined Physical Inventory
    |--------------------------------------------------------------------------
    */

    $this->assertSame(
        20 + $expectedQuantityChange,

        (int) $firstVariant->stock
            + (int) $secondVariant->stock
    );

    /*
    |--------------------------------------------------------------------------
    | Verify Transaction Cleanup
    |--------------------------------------------------------------------------
    */

    $this->assertSame(
        0,
        DB::connection()->transactionLevel()
    );
}
}