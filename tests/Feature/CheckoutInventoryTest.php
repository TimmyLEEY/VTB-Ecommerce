<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Address;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Order;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\OrderService;
use App\Services\OrderExpiryService;
use Database\Seeders\ProductSeeder;
use Database\Seeders\ShippingSeeder;
use Database\Seeders\StoreSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CheckoutInventoryTest extends TestCase
{
    use RefreshDatabase;

    private User $customer;

    private Address $address;

    private Cart $cart;

    private CartItem $cartItem;

    private ProductVariant $variant;

    private OrderService $orderService;

    private int $originalStock;

    protected function setUp(): void
    {
        parent::setUp();

        /*
        |--------------------------------------------------------------------------
        | Seed Isolated Testing Database
        |--------------------------------------------------------------------------
        */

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
        | Create Test Customer
        |--------------------------------------------------------------------------
        */

        $this->customer = User::factory()->create([
            'name' => 'VTB Test Customer',
            'email' => 'customer@example.test',
            'email_verified_at' => now(),
            'role' => 'customer',
            'is_active' => true,
            'security_version' => 1,
        ]);

        /*
        |--------------------------------------------------------------------------
        | Create Delivery Address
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
    'address_line_2' => null,
    'postal_code' => null,
    'landmark' => null,
    'is_default' => true,
])->saveOrFail();

        /*
        |--------------------------------------------------------------------------
        | Select Available Product
        |--------------------------------------------------------------------------
        */

        $this->variant = ProductVariant::query()

            ->where('is_active', true)

            ->where('stock', '>=', 5)

            ->where('reserved_stock', 0)

            ->orderBy('id')

            ->firstOrFail();

        $this->originalStock = (int)
            $this->variant->stock;

        /*
        |--------------------------------------------------------------------------
        | Create Shopping Bag
        |--------------------------------------------------------------------------
        */

        $this->cart = new Cart();

        $this->cart->forceFill([
            'user_id' => $this->customer->id,
        ])->saveOrFail();

        $this->cartItem = new CartItem();

        $this->cartItem->forceFill([
            'cart_id' => $this->cart->id,
            'product_variant_id' => $this->variant->id,
            'quantity' => 2,
        ])->saveOrFail();

        $this->orderService = app(
            OrderService::class
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Checkout Helpers
    |--------------------------------------------------------------------------
    */

    private function preview(): array
    {
        return $this->orderService->preview(
            $this->customer,
            $this->address->id
        );
    }

    private function createOrder(
        ?array $preview = null
    ): Order {

        $preview ??= $this->preview();

        return $this->orderService->createOrder(
            $this->customer,
            $this->address->id,
            $preview['checkout_token'],
            $preview['checkout_fingerprint']
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 1: Checkout Calculation
    |--------------------------------------------------------------------------
    */

    public function test_checkout_calculates_correct_totals(): void
    {
        $preview = $this->preview();

        $this->assertSame(
            'NGN',
            $preview['currency']
        );

        $this->assertSame(
            2,
            (int) $preview['item_count']
        );

        $this->assertCount(
            1,
            $preview['items']
        );

        $item = $preview['items'][0];

        $this->assertSame(
            (int) $item['unit_price_minor'] * 2,
            (int) $preview['subtotal_minor']
        );

        $this->assertSame(

            (int) $preview['subtotal_minor']

            - (int) $preview['discount_minor']

            + (int) $preview['shipping_fee_minor']

            + (int) $preview['tax_minor'],

            (int) $preview['total_minor']
        );

        $this->assertNotEmpty(
            $preview['checkout_token']
        );

        $this->assertMatchesRegularExpression(
            '/^[a-f0-9]{64}$/',
            $preview['checkout_fingerprint']
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 2: Order Creation
    |--------------------------------------------------------------------------
    */

    public function test_customer_can_create_order(): void
    {
        $preview = $this->preview();

        $order = $this->createOrder($preview);

        $this->assertSame(
            OrderStatus::AwaitingPayment,
            $order->status
        );

        $this->assertSame(
            PaymentStatus::Unpaid,
            $order->payment_status
        );

        $this->assertSame(
            (int) $preview['total_minor'],
            $order->total_minor
        );

        $this->assertSame(
            0,
            $order->paid_minor
        );

        $this->assertSame(
            $this->customer->id,
            (int) $order->user_id
        );

        $this->assertCount(
            1,
            $order->items
        );

        $this->assertNotNull(
            $order->shippingAddress
        );

        $this->assertNotNull(
            $order->expires_at
        );

        $this->assertTrue(
            $order->expires_at->isFuture()
        );

        $this->assertDatabaseCount(
            'orders',
            1
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 3: Shopping Bag Snapshot
    |--------------------------------------------------------------------------
    */

    public function test_order_preserves_original_cart_snapshot(): void
    {
        $order = $this->createOrder();

        $snapshot = $order->cart_snapshot;

        $this->assertIsArray($snapshot);

        $this->assertSame(
            (int) $this->cart->id,
            $snapshot['cart_id']
        );

        $this->assertCount(
            1,
            $snapshot['items']
        );

        $this->assertSame(
            (int) $this->cartItem->id,
            $snapshot['items'][0]['cart_item_id']
        );

        $this->assertSame(
            (int) $this->variant->id,
            $snapshot['items'][0]['product_variant_id']
        );

        $this->assertSame(
            2,
            $snapshot['items'][0]['quantity']
        );

        $this->assertNull(
            $order->cart_cleaned_at
        );

        $this->assertNull(
            $order->confirmation_email_sent_at
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 4: Inventory Reservation
    |--------------------------------------------------------------------------
    */

    public function test_order_reserves_inventory_without_consuming_stock(): void
    {
        $order = $this->createOrder();

        $variant = $this->variant->fresh();

        $this->assertSame(
            $this->originalStock,
            (int) $variant->stock
        );

        $this->assertSame(
            2,
            (int) $variant->reserved_stock
        );

        $this->assertSame(
            $this->originalStock - 2,
            (int) $variant->available_stock
        );

        $this->assertDatabaseHas(
            'inventory_reservations',
            [
                'order_id' => $order->id,
                'product_variant_id' => $variant->id,
                'quantity' => 2,
                'status' => 'active',
            ]
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 5: Duplicate Checkout Protection
    |--------------------------------------------------------------------------
    */

    public function test_duplicate_checkout_returns_existing_order(): void
    {
        $preview = $this->preview();

        $firstOrder = $this->createOrder($preview);

        $secondOrder = $this->createOrder($preview);

        $this->assertSame(
            $firstOrder->id,
            $secondOrder->id
        );

        $this->assertDatabaseCount(
            'orders',
            1
        );

        $this->assertSame(
            2,
            (int) $this->variant
                ->fresh()
                ->reserved_stock
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 6: Modified Checkout Fingerprint
    |--------------------------------------------------------------------------
    */

    public function test_modified_checkout_fingerprint_is_rejected(): void
    {
        $preview = $this->preview();

        $preview['checkout_fingerprint'] =
            str_repeat('0', 64);

        try {

            $this->createOrder($preview);

            $this->fail(
                'Modified checkout fingerprint was accepted.'
            );

        } catch (ValidationException $exception) {

            $this->assertArrayHasKey(
                'checkout',
                $exception->errors()
            );
        }

        $this->assertDatabaseCount(
            'orders',
            0
        );

        $this->assertSame(
            0,
            (int) $this->variant
                ->fresh()
                ->reserved_stock
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 7: Shopping Bag Changes After Preview
    |--------------------------------------------------------------------------
    */

    public function test_changed_cart_requires_new_checkout_preview(): void
    {
        $preview = $this->preview();

        $this->cartItem->forceFill([
            'quantity' => 3,
        ])->saveOrFail();

        try {

            $this->createOrder($preview);

            $this->fail(
                'An outdated checkout preview was accepted.'
            );

        } catch (ValidationException $exception) {

            $this->assertArrayHasKey(
                'checkout',
                $exception->errors()
            );
        }

        $this->assertDatabaseCount(
            'orders',
            0
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 8: Multiple Outstanding Orders
    |--------------------------------------------------------------------------
    */

    public function test_customer_cannot_create_multiple_outstanding_orders(): void
    {
        $firstPreview = $this->preview();

        $secondPreview = $this->preview();

        $this->createOrder($firstPreview);

        try {

            $this->createOrder($secondPreview);

            $this->fail(
                'A second outstanding order was created.'
            );

        } catch (ValidationException $exception) {

            $this->assertArrayHasKey(
                'checkout',
                $exception->errors()
            );
        }

        $this->assertDatabaseCount(
            'orders',
            1
        );

        $this->assertSame(
            2,
            (int) $this->variant
                ->fresh()
                ->reserved_stock
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 9: Expired Reservation
    |--------------------------------------------------------------------------
    */

    public function test_expired_unpaid_order_releases_inventory(): void
    {
        $order = $this->createOrder();

        $this->travel(31)->minutes();

        $expiryService = app(
            OrderExpiryService::class
        );

        $this->assertTrue(
            $expiryService->expireUnpaidOrder($order)
        );

        $order->refresh();

        $variant = $this->variant->fresh();

        $this->assertSame(
            OrderStatus::Expired,
            $order->status
        );

        $this->assertSame(
            0,
            (int) $variant->reserved_stock
        );

        $this->assertSame(
            $this->originalStock,
            (int) $variant->stock
        );

        $this->assertDatabaseHas(
            'inventory_reservations',
            [
                'order_id' => $order->id,
                'status' => 'expired',
            ]
        );

        $this->assertDatabaseHas(
            'cart_items',
            [
                'id' => $this->cartItem->id,
                'quantity' => 2,
            ]
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 10: Repeated Expiry Protection
    |--------------------------------------------------------------------------
    */

    public function test_repeated_expiry_does_not_release_inventory_twice(): void
    {
        $order = $this->createOrder();

        $this->travel(31)->minutes();

        $expiryService = app(
            OrderExpiryService::class
        );

        $expiryService->expireUnpaidOrder($order);

        $expiryService->expireUnpaidOrder($order);

        $variant = $this->variant->fresh();

        $this->assertSame(
            0,
            (int) $variant->reserved_stock
        );

        $this->assertSame(
            $this->originalStock,
            (int) $variant->stock
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 11: Checkout After Expiry
    |--------------------------------------------------------------------------
    */

    public function test_customer_can_start_new_checkout_after_unpaid_expiry(): void
    {
        $oldOrder = $this->createOrder();

        $this->travel(31)->minutes();

        $newPreview = $this->preview();

        $newOrder = $this->createOrder(
            $newPreview
        );

        $this->assertNotSame(
            $oldOrder->id,
            $newOrder->id
        );

        $this->assertSame(
            OrderStatus::Expired,
            $oldOrder->fresh()->status
        );

        $this->assertSame(
            OrderStatus::AwaitingPayment,
            $newOrder->status
        );

        $this->assertDatabaseCount(
            'orders',
            2
        );

        $this->assertSame(
            2,
            (int) $this->variant
                ->fresh()
                ->reserved_stock
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 12: Delivery Address Ownership
    |--------------------------------------------------------------------------
    */

    public function test_customer_cannot_use_another_customers_address(): void
    {
        $anotherCustomer = User::factory()->create([
            'email_verified_at' => now(),
            'role' => 'customer',
            'is_active' => true,
            'security_version' => 1,
        ]);

        $foreignAddress = $this->address->replicate();

        $foreignAddress->forceFill([
            'user_id' => $anotherCustomer->id,
        ])->saveOrFail();

        try {

            $this->orderService->preview(
                $this->customer,
                $foreignAddress->id
            );

            $this->fail(
                'Another customer address was accepted.'
            );

        } catch (ValidationException $exception) {

            $this->assertArrayHasKey(
                'address_id',
                $exception->errors()
            );
        }

        $this->assertDatabaseCount(
            'orders',
            0
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 13: Insufficient Stock
    |--------------------------------------------------------------------------
    */

    public function test_checkout_rejects_insufficient_stock(): void
    {
        $this->cartItem->forceFill([
            'quantity' => $this->originalStock + 1,
        ])->saveOrFail();

        try {

            $this->preview();

            $this->fail(
                'Checkout accepted unavailable stock.'
            );

        } catch (ValidationException $exception) {

            $this->assertArrayHasKey(
                'cart',
                $exception->errors()
            );
        }

        $this->assertDatabaseCount(
            'orders',
            0
        );

        $this->assertSame(
            0,
            (int) $this->variant
                ->fresh()
                ->reserved_stock
        );
    }
}