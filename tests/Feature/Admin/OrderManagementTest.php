<?php

namespace Tests\Feature\Admin;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\FulfillmentStatus;
use App\Models\Address;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Order;
use App\Models\Payment;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\OrderService;
use App\Services\PaymentService;
use App\Services\PaystackService;
use Database\Seeders\ProductSeeder;
use Database\Seeders\ShippingSeeder;
use Database\Seeders\StoreSettingsSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Mockery;
use Tests\TestCase;

class OrderManagementTest extends TestCase
{
    use DatabaseMigrations;

    private User $customer;

    private User $admin;

    private Order $order;

    private ProductVariant $variant;

    private int $originalStock;

    private $gateway;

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
        | Create Customer
        |--------------------------------------------------------------------------
        */

        $this->customer = User::factory()->create([
            'name' => 'VTB Order Customer',
            'email' => 'order-customer@example.test',
            'email_verified_at' => now(),
            'role' => 'customer',
            'is_active' => true,
            'security_version' => 1,
        ]);

        /*
        |--------------------------------------------------------------------------
        | Create Administrator
        |--------------------------------------------------------------------------
        */

        $this->admin = $this->createAdministrator([
            'dashboard.view',
            'orders.manage',
        ]);

        /*
        |--------------------------------------------------------------------------
        | Create Delivery Address
        |--------------------------------------------------------------------------
        */

        $address = new Address();

        $address->forceFill([
            'user_id' => $this->customer->id,
            'label' => 'Home',
            'recipient_name' => $this->customer->name,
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
        | Create Shopping Bag
        |--------------------------------------------------------------------------
        */

        $this->variant = ProductVariant::query()
            ->where('is_active', true)
            ->where('stock', '>=', 5)
            ->where('reserved_stock', 0)
            ->orderBy('id')
            ->firstOrFail();

        $this->originalStock =
            (int) $this->variant->stock;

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
        | Mock External Payment Gateway
        |--------------------------------------------------------------------------
        */

        $this->gateway = Mockery::mock(
            PaystackService::class
        );

        $this->gateway
            ->shouldReceive('getEnvironment')
            ->andReturn('test');

        $this->gateway
            ->shouldReceive('getMerchantAccount')
            ->andReturn('vtb-testing');

        $this->gateway
            ->shouldReceive('getCurrency')
            ->andReturn('NGN');

        $this->gateway
            ->shouldReceive('isCardEnabled')
            ->andReturn(true);

        $this->gateway
            ->shouldReceive('isBankTransferEnabled')
            ->andReturn(false);

        $this->app->instance(
            PaystackService::class,
            $this->gateway
        );

        /*
        |--------------------------------------------------------------------------
        | Create Actual Checkout Order
        |--------------------------------------------------------------------------
        */

        $orderService = app(OrderService::class);

        $preview = $orderService->preview(
            $this->customer,
            $address->id
        );

        $this->order = $orderService->createOrder(
            $this->customer,
            $address->id,
            $preview['checkout_token'],
            $preview['checkout_fingerprint']
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Administrator Helpers
    |--------------------------------------------------------------------------
    */

    private function createAdministrator(
        array $permissions
    ): User {

        return User::factory()->create([
            'role' => 'admin',
            'admin_role' => 'staff',
            'admin_permissions' => $permissions,
            'is_active' => true,
            'email_verified_at' => now(),
            'security_version' => 1,
        ]);
    }

    private function authenticateUser(User $user): void
    {
        $this->actingAs($user)->withSession([
            'security_version' => $user->security_version,
            'security_user_id' => $user->id,
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Confirm Payment Through Actual Payment Service
    |--------------------------------------------------------------------------
    */

    private function confirmPayment(): Payment
    {
        $this->gateway
            ->shouldReceive('initializeCardPayment')
            ->once()
            ->andReturnUsing(function (
                $email,
                $amountMinor,
                $reference,
                $callbackUrl
            ) {

                $this->assertSame(
                    $this->customer->email,
                    $email
                );

                $this->assertSame(
                    $this->order->total_minor,
                    $amountMinor
                );

                return [
                    'reference' => $reference,
                    'authorization_url' =>
                        'https://checkout.paystack.com/vtb-test',
                    'access_code' => 'vtb-test-access-code',
                    'provider_status' => 'initialized',
                    'environment' => 'test',
                    'merchant_account' => 'vtb-testing',
                ];
            });

        $paymentService = app(PaymentService::class);

        $payment = $paymentService->initializePayment(
            $this->customer,
            $this->order,
            'card',
            'http://localhost/payment/callback'
        );

        $this->gateway
            ->shouldReceive('verifyTransaction')
            ->once()
            ->with($payment->reference)
            ->andReturn([
                'provider_transaction_id' => '987654321',
                'reference' => $payment->reference,
                'provider_status' => 'success',
                'environment' => 'test',
                'merchant_account' => 'vtb-testing',
                'amount_minor' => $payment->amount_minor,
                'requested_amount_minor' =>
                    $payment->amount_minor,
                'currency' => 'NGN',
                'channel' => 'card',
                'fee_minor' => 10000,
                'paid_at' => now()->utc()->toIso8601String(),
                'is_successful' => true,
            ]);

        $verified = $paymentService->verifyPayment(
            $payment
        );

        $this->order->refresh();

        $this->assertTrue($verified->isVerified());

        $this->assertTrue($verified->isApplied());

        $this->assertTrue($this->order->isPaid());

        $this->assertSame(
            OrderStatus::Confirmed,
            $this->order->status
        );

        $this->assertSame(
            $this->originalStock - 2,
            (int) $this->variant->fresh()->stock
        );

        return $verified;
    }

    /*
    |--------------------------------------------------------------------------
    | Fulfillment Request Helper
    |--------------------------------------------------------------------------
    */

    private function updateFulfillment(
        FulfillmentStatus $status,
        ?string $reason = null
    ) {

        return $this->from(
            route('admin.orders.show', $this->order)
        )->patch(
            route(
                'admin.orders.fulfillment.update',
                $this->order
            ),
            [
                'fulfillment_status' => $status->value,
                'reason' => $reason,
            ]
        );
    }

    private function fulfillmentHistoryCount(): int
    {
        return $this->order
            ->statusHistories()
            ->where('status_type', 'fulfillment')
            ->count();
    }

    /*
    |--------------------------------------------------------------------------
    | Test 1: Guest Access
    |--------------------------------------------------------------------------
    */

    public function test_guest_cannot_access_orders(): void
    {
        $this->get(route('admin.orders.index'))
            ->assertRedirect(route('admin.login'));

        $this->get(
            route('admin.orders.show', $this->order)
        )->assertRedirect(route('admin.login'));

        $this->updateFulfillment(
            FulfillmentStatus::Preparing
        )->assertRedirect(route('admin.login'));
    }

    /*
    |--------------------------------------------------------------------------
    | Test 2: Customer Access
    |--------------------------------------------------------------------------
    */

    public function test_customer_cannot_access_admin_orders(): void
    {
        $this->authenticateUser($this->customer);

        $this->get(route('admin.orders.index'))
            ->assertForbidden();

        $this->get(
            route('admin.orders.show', $this->order)
        )->assertForbidden();

        $this->updateFulfillment(
            FulfillmentStatus::Preparing
        )->assertForbidden();
    }

    /*
    |--------------------------------------------------------------------------
    | Test 3: Administrator Without Permission
    |--------------------------------------------------------------------------
    */

    public function test_administrator_without_permission_is_denied(): void
    {
        $unauthorizedAdmin = $this->createAdministrator([
            'dashboard.view',
        ]);

        $this->authenticateUser($unauthorizedAdmin);

        $this->get(route('admin.orders.index'))
            ->assertForbidden();

        $this->get(
            route('admin.orders.show', $this->order)
        )->assertForbidden();

        $this->updateFulfillment(
            FulfillmentStatus::Preparing
        )->assertForbidden();

        $this->assertSame(
            FulfillmentStatus::Unfulfilled,
            $this->order->fresh()->fulfillment_status
        );

        $this->assertSame(
            0,
            $this->fulfillmentHistoryCount()
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 4: Authorized Orders Dashboard
    |--------------------------------------------------------------------------
    */

    public function test_authorized_administrator_can_view_orders(): void
    {
        $this->authenticateUser($this->admin);

        $this->get(route('admin.orders.index'))
            ->assertOk()
            ->assertViewIs('admin.orders.index')
            ->assertSee($this->order->order_number);
    }

    /*
    |--------------------------------------------------------------------------
    | Test 5: Individual Order Details
    |--------------------------------------------------------------------------
    */

    public function test_administrator_can_view_order_details(): void
    {
        $this->authenticateUser($this->admin);

        $this->get(
            route('admin.orders.show', $this->order)
        )
            ->assertOk()
            ->assertViewIs('admin.orders.show')
            ->assertSee($this->order->order_number)
            ->assertSee($this->customer->name);
    }

    /*
    |--------------------------------------------------------------------------
    | Test 6: Paid Order Can Enter Preparation
    |--------------------------------------------------------------------------
    */

    public function test_administrator_can_prepare_paid_order(): void
    {
        $this->confirmPayment();

        $this->authenticateUser($this->admin);

        $this->updateFulfillment(
            FulfillmentStatus::Preparing
        )
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $order = $this->order->fresh();

        $this->assertSame(
            FulfillmentStatus::Preparing,
            $order->fulfillment_status
        );

        $this->assertSame(
            OrderStatus::Processing,
            $order->status
        );

        $this->assertSame(
            PaymentStatus::Paid,
            $order->payment_status
        );

        $this->assertNotNull(
            $order->processing_at
        );

        $this->assertDatabaseHas(
            'order_status_histories',
            [
                'order_id' => $order->id,
                'changed_by' => $this->admin->id,
                'actor_type' => 'admin',
                'status_type' => 'fulfillment',
                'previous_status' => 'unfulfilled',
                'new_status' => 'preparing',
                'is_customer_visible' => true,
            ]
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 7: Unpaid Order Cannot Be Fulfilled
    |--------------------------------------------------------------------------
    */

    public function test_unpaid_order_cannot_be_fulfilled(): void
    {
        $this->authenticateUser($this->admin);

        $this->updateFulfillment(
            FulfillmentStatus::Preparing
        )
            ->assertRedirect()
            ->assertSessionHasErrors();

        $order = $this->order->fresh();

        $this->assertSame(
            OrderStatus::AwaitingPayment,
            $order->status
        );

        $this->assertSame(
            PaymentStatus::Unpaid,
            $order->payment_status
        );

        $this->assertSame(
            FulfillmentStatus::Unfulfilled,
            $order->fulfillment_status
        );

        $this->assertSame(
            $this->originalStock,
            (int) $this->variant->fresh()->stock
        );

        $this->assertSame(
            2,
            (int) $this->variant->fresh()->reserved_stock
        );

        $this->assertSame(
            0,
            $this->fulfillmentHistoryCount()
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 8: Invalid Fulfillment Transition
    |--------------------------------------------------------------------------
    */

    public function test_administrator_cannot_skip_fulfillment_stages(): void
    {
        $this->confirmPayment();

        $this->authenticateUser($this->admin);

        $this->updateFulfillment(
            FulfillmentStatus::Delivered
        )
            ->assertRedirect()
            ->assertSessionHasErrors();

        $order = $this->order->fresh();

        $this->assertSame(
            FulfillmentStatus::Unfulfilled,
            $order->fulfillment_status
        );

        $this->assertSame(
            OrderStatus::Confirmed,
            $order->status
        );

        $this->assertNull(
            $order->delivered_at
        );

        $this->assertSame(
            0,
            $this->fulfillmentHistoryCount()
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 9: Duplicate Fulfillment Update
    |--------------------------------------------------------------------------
    */

    public function test_duplicate_fulfillment_update_does_not_duplicate_history(): void
    {
        $this->confirmPayment();

        $this->authenticateUser($this->admin);

        $this->updateFulfillment(
            FulfillmentStatus::Preparing
        )
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $firstHistoryCount =
            $this->fulfillmentHistoryCount();

        $this->assertSame(
            1,
            $firstHistoryCount
        );

        $this->updateFulfillment(
            FulfillmentStatus::Preparing
        )
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame(
            $firstHistoryCount,
            $this->fulfillmentHistoryCount()
        );

        $this->assertSame(
            FulfillmentStatus::Preparing,
            $this->order->fresh()->fulfillment_status
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 10: Failed Delivery Requires Reason
    |--------------------------------------------------------------------------
    */

    public function test_failed_delivery_requires_reason(): void
    {
        $this->confirmPayment();

        $this->order->forceFill([
    'courier_name' => 'VTB Test Courier',
    'tracking_number' => 'VTB-TEST-001',
])->saveOrFail();

        $this->authenticateUser($this->admin);

        foreach ([
            FulfillmentStatus::Preparing,
            FulfillmentStatus::Packed,
            FulfillmentStatus::AwaitingDispatch,
            FulfillmentStatus::Shipped,
        ] as $status) {

            $this->updateFulfillment($status)
                ->assertRedirect()
                ->assertSessionHasNoErrors();
        }

        $this->assertSame(
            FulfillmentStatus::Shipped,
            $this->order->fresh()->fulfillment_status
        );

        $historyCount =
            $this->fulfillmentHistoryCount();

        $this->updateFulfillment(
            FulfillmentStatus::DeliveryFailed
        )
            ->assertRedirect()
            ->assertSessionHasErrors('reason');

        $this->assertSame(
            FulfillmentStatus::Shipped,
            $this->order->fresh()->fulfillment_status
        );

        $this->assertSame(
            $historyCount,
            $this->fulfillmentHistoryCount()
        );

        $this->updateFulfillment(
            FulfillmentStatus::DeliveryFailed,
            'Customer was unavailable at the delivery address.'
        )
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $this->assertSame(
            FulfillmentStatus::DeliveryFailed,
            $this->order->fresh()->fulfillment_status
        );

        $this->assertDatabaseHas(
            'order_status_histories',
            [
                'order_id' => $this->order->id,
                'changed_by' => $this->admin->id,
                'status_type' => 'fulfillment',
                'previous_status' => 'shipped',
                'new_status' => 'delivery_failed',
                'reason' =>
                    'Customer was unavailable at the delivery address.',
            ]
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 11: Complete Fulfillment Journey
    |--------------------------------------------------------------------------
    */

    public function test_successful_delivery_completes_order(): void
    {
        $this->confirmPayment();

        $this->order->forceFill([
    'courier_name' => 'VTB Test Courier',
    'tracking_number' => 'VTB-TEST-001',
])->saveOrFail();

        $this->authenticateUser($this->admin);

        $statuses = [
            FulfillmentStatus::Preparing,
            FulfillmentStatus::Packed,
            FulfillmentStatus::AwaitingDispatch,
            FulfillmentStatus::Shipped,
            FulfillmentStatus::OutForDelivery,
            FulfillmentStatus::Delivered,
        ];

        foreach ($statuses as $status) {

            $this->updateFulfillment($status)
                ->assertRedirect()
                ->assertSessionHasNoErrors();

            $this->assertSame(
                $status,
                $this->order->fresh()->fulfillment_status
            );
        }

        $order = $this->order->fresh();

        $this->assertSame(
            OrderStatus::Completed,
            $order->status
        );

        $this->assertSame(
            FulfillmentStatus::Delivered,
            $order->fulfillment_status
        );

        $this->assertSame(
            PaymentStatus::Paid,
            $order->payment_status
        );

        $this->assertNotNull($order->processing_at);

        $this->assertNotNull($order->packed_at);

        $this->assertNotNull($order->shipped_at);

        $this->assertNotNull($order->delivered_at);

        $this->assertSame(
            6,
            $this->fulfillmentHistoryCount()
        );

        $this->assertDatabaseHas(
            'order_status_histories',
            [
                'order_id' => $order->id,
                'changed_by' => $this->admin->id,
                'status_type' => 'order',
                'previous_status' => 'processing',
                'new_status' => 'completed',
            ]
        );

        /*
         * Fulfillment must not deduct inventory again.
         */

        $variant = $this->variant->fresh();

        $this->assertSame(
            $this->originalStock - 2,
            (int) $variant->stock
        );

        $this->assertSame(
            0,
            (int) $variant->reserved_stock
        );

        $this->assertSame(
            $order->total_minor,
            $order->paid_minor
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 12: Permission Revocation
    |--------------------------------------------------------------------------
    */

    public function test_revoked_order_permission_blocks_fulfillment(): void
    {
        $this->confirmPayment();

        $this->authenticateUser($this->admin);

        $this->admin->forceFill([
            'admin_permissions' => [
                'dashboard.view',
            ],
        ])->saveOrFail();

        $this->updateFulfillment(
            FulfillmentStatus::Preparing
        )->assertForbidden();

        $this->assertSame(
            FulfillmentStatus::Unfulfilled,
            $this->order->fresh()->fulfillment_status
        );

        $this->assertSame(
            0,
            $this->fulfillmentHistoryCount()
        );
    }





    /*
|--------------------------------------------------------------------------
| Cancellation Request Helper
|--------------------------------------------------------------------------
*/

private function cancelOrder(
    string $reason = 'Customer requested cancellation.',
    bool $confirmed = true
) {

    return $this->from(
        route('admin.orders.show', $this->order)
    )->patch(
        route('admin.orders.cancel', $this->order),
        [
            'cancellation_reason' => $reason,
            'confirm_cancellation' => $confirmed ? '1' : '0',
        ]
    );
}

/*
|--------------------------------------------------------------------------
| Test 13: Cancel Unpaid Order and Release Inventory
|--------------------------------------------------------------------------
*/

public function test_administrator_can_cancel_unpaid_order(): void
{
    $this->authenticateUser($this->admin);

    $this->assertSame(
        2,
        (int) $this->variant->fresh()->reserved_stock
    );

    $this->cancelOrder()
        ->assertRedirect(
            route('admin.orders.show', $this->order)
        )
        ->assertSessionHasNoErrors();

    $order = $this->order->fresh();

    $this->assertSame(
        OrderStatus::Cancelled,
        $order->status
    );

    $this->assertSame(
        FulfillmentStatus::Cancelled,
        $order->fulfillment_status
    );

    $this->assertSame(
        PaymentStatus::Unpaid,
        $order->payment_status
    );

    $this->assertNotNull(
        $order->cancelled_at
    );

    $this->assertSame(
        'Customer requested cancellation.',
        $order->cancellation_reason
    );

    $this->assertSame(
        0,
        (int) $order->paid_minor
    );

    $this->assertSame(
        0,
        (int) $order->refunded_minor
    );

    /*
     * Physical inventory must remain unchanged.
     */

    $variant = $this->variant->fresh();

    $this->assertSame(
        $this->originalStock,
        (int) $variant->stock
    );

    $this->assertSame(
        0,
        (int) $variant->reserved_stock
    );

    /*
     * Confirm reservation release.
     */

    $reservations = $order
        ->inventoryReservations()
        ->get();

    $this->assertNotEmpty($reservations);

    foreach ($reservations as $reservation) {

        $this->assertSame(
            'released',
            $reservation->status->value
        );

        $this->assertNotNull(
            $reservation->released_at
        );
    }

    /*
     * Confirm order history.
     */

    $this->assertDatabaseHas(
        'order_status_histories',
        [
            'order_id' => $order->id,
            'changed_by' => $this->admin->id,
            'status_type' => 'order',
            'previous_status' => 'awaiting_payment',
            'new_status' => 'cancelled',
            'is_customer_visible' => true,
        ]
    );

    $this->assertDatabaseHas(
        'order_status_histories',
        [
            'order_id' => $order->id,
            'status_type' => 'fulfillment',
            'previous_status' => 'unfulfilled',
            'new_status' => 'cancelled',
        ]
    );

    /*
     * Confirm administrator audit record.
     */

    $this->assertDatabaseHas(
        'admin_activity_logs',
        [
            'actor_id' => $this->admin->id,
            'action' => 'order.cancelled',
        ]
    );
}

/*
|--------------------------------------------------------------------------
| Test 14: Paid Order Cannot Be Directly Cancelled
|--------------------------------------------------------------------------
*/

public function test_paid_order_cannot_be_directly_cancelled(): void
{
    $this->confirmPayment();

    $this->authenticateUser($this->admin);

    $this->cancelOrder()
        ->assertRedirect()
        ->assertSessionHasErrors('cancellation');

    $order = $this->order->fresh();

    $this->assertSame(
        OrderStatus::Confirmed,
        $order->status
    );

    $this->assertSame(
        PaymentStatus::Paid,
        $order->payment_status
    );

    $this->assertSame(
        FulfillmentStatus::Unfulfilled,
        $order->fulfillment_status
    );

    $this->assertNull(
        $order->cancelled_at
    );

    $this->assertSame(
        $order->total_minor,
        $order->paid_minor
    );

    $this->assertSame(
        0,
        (int) $order->refunded_minor
    );

    $this->assertSame(
        $this->originalStock - 2,
        (int) $this->variant->fresh()->stock
    );

    $this->assertSame(
        0,
        (int) $this->variant->fresh()->reserved_stock
    );

    $this->assertDatabaseMissing(
        'admin_activity_logs',
        [
            'actor_id' => $this->admin->id,
            'action' => 'order.cancelled',
        ]
    );
}

/*
|--------------------------------------------------------------------------
| Test 15: Existing Payment Attempt Blocks Cancellation
|--------------------------------------------------------------------------
*/

public function test_existing_payment_attempt_blocks_cancellation(): void
{
    $this->gateway
        ->shouldReceive('initializeCardPayment')
        ->once()
        ->andReturnUsing(function (
            $email,
            $amountMinor,
            $reference,
            $callbackUrl
        ) {

            return [
                'reference' => $reference,

                'authorization_url' =>
                    'https://checkout.paystack.com/vtb-test',

                'access_code' =>
                    'vtb-test-access-code',

                'provider_status' => 'initialized',

                'environment' => 'test',

                'merchant_account' => 'vtb-testing',
            ];
        });

    $payment = app(PaymentService::class)
        ->initializePayment(
            $this->customer,
            $this->order,
            'card',
            'http://localhost/payment/callback'
        );

    $this->assertTrue($payment->exists);

    $before = $this->order->fresh();

    $this->authenticateUser($this->admin);

    $this->cancelOrder()
        ->assertRedirect()
        ->assertSessionHasErrors('cancellation');

    $order = $this->order->fresh();

    $this->assertSame(
        $before->status,
        $order->status
    );

    $this->assertSame(
        $before->payment_status,
        $order->payment_status
    );

    $this->assertNull(
        $order->cancelled_at
    );

    $this->assertSame(
        $this->originalStock,
        (int) $this->variant->fresh()->stock
    );

    $this->assertSame(
        2,
        (int) $this->variant->fresh()->reserved_stock
    );

    $this->assertDatabaseHas(
        'payments',
        [
            'id' => $payment->id,
            'order_id' => $order->id,
        ]
    );

    $this->assertDatabaseMissing(
        'admin_activity_logs',
        [
            'actor_id' => $this->admin->id,
            'action' => 'order.cancelled',
        ]
    );
}

/*
|--------------------------------------------------------------------------
| Test 16: Duplicate Cancellation Is Idempotent
|--------------------------------------------------------------------------
*/

public function test_duplicate_cancellation_does_not_release_inventory_twice(): void
{
    $this->authenticateUser($this->admin);

    $this->cancelOrder()
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $firstOrder = $this->order->fresh();

    $firstHistoryCount = $this->order
        ->statusHistories()
        ->count();

    $firstMovementCount = $this->order
        ->inventoryMovements()
        ->count();

    $this->assertSame(
        OrderStatus::Cancelled,
        $firstOrder->status
    );

    $this->assertNotNull(
        $firstOrder->cancelled_at
    );

    $this->cancelOrder('Repeated cancellation request.')
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $order = $this->order->fresh();

    $this->assertSame(
        OrderStatus::Cancelled,
        $order->status
    );

    $this->assertSame(
        $firstOrder->cancellation_reason,
        $order->cancellation_reason
    );

    $this->assertSame(
        $firstOrder->cancelled_at->toDateTimeString(),
        $order->cancelled_at->toDateTimeString()
    );

    $this->assertSame(
        $firstHistoryCount,
        $order->statusHistories()->count()
    );

    $this->assertSame(
        $firstMovementCount,
        $order->inventoryMovements()->count()
    );

    $this->assertSame(
        $this->originalStock,
        (int) $this->variant->fresh()->stock
    );

    $this->assertSame(
        0,
        (int) $this->variant->fresh()->reserved_stock
    );

    $auditCount = \Illuminate\Support\Facades\DB::table(
        'admin_activity_logs'
    )
        ->where('actor_id', $this->admin->id)
        ->where('action', 'order.cancelled')
        ->count();

    $this->assertSame(
        1,
        $auditCount
    );
}

/*
|--------------------------------------------------------------------------
| Test 17: Unauthorized Cancellation Is Blocked
|--------------------------------------------------------------------------
*/

public function test_unauthorized_users_cannot_cancel_orders(): void
{
    /*
     * Guest.
     */

    $this->cancelOrder()
        ->assertRedirect(route('admin.login'));

    /*
     * Customer.
     */

    $this->authenticateUser($this->customer);

    $this->cancelOrder()
        ->assertForbidden();

    /*
     * Administrator without order permission.
     */

    $unauthorizedAdmin = $this->createAdministrator([
        'dashboard.view',
    ]);

    $this->authenticateUser($unauthorizedAdmin);

    $this->cancelOrder()
        ->assertForbidden();

    $order = $this->order->fresh();

    $this->assertSame(
        OrderStatus::AwaitingPayment,
        $order->status
    );

    $this->assertSame(
        FulfillmentStatus::Unfulfilled,
        $order->fulfillment_status
    );

    $this->assertNull(
        $order->cancelled_at
    );

    $this->assertSame(
        $this->originalStock,
        (int) $this->variant->fresh()->stock
    );

    $this->assertSame(
        2,
        (int) $this->variant->fresh()->reserved_stock
    );

    $this->assertSame(
        0,
        $this->fulfillmentHistoryCount()
    );
}

/*
|--------------------------------------------------------------------------
| Test 18: Cancellation Requires Reason and Confirmation
|--------------------------------------------------------------------------
*/

public function test_cancellation_requires_reason_and_confirmation(): void
{
    $this->authenticateUser($this->admin);

    /*
     * Missing reason.
     */

    $this->cancelOrder('')
        ->assertRedirect()
        ->assertSessionHasErrors(
            'cancellation_reason'
        );

    /*
     * Missing confirmation.
     */

    $this->cancelOrder(
        'Customer requested cancellation.',
        false
    )
        ->assertRedirect()
        ->assertSessionHasErrors(
            'confirm_cancellation'
        );

    /*
     * Excessively long reason.
     */

    $this->cancelOrder(str_repeat('A', 501))
        ->assertRedirect()
        ->assertSessionHasErrors(
            'cancellation_reason'
        );

    $order = $this->order->fresh();

    $this->assertSame(
        OrderStatus::AwaitingPayment,
        $order->status
    );

    $this->assertNull(
        $order->cancelled_at
    );

    $this->assertSame(
        $this->originalStock,
        (int) $this->variant->fresh()->stock
    );

    $this->assertSame(
        2,
        (int) $this->variant->fresh()->reserved_stock
    );

    $this->assertDatabaseMissing(
        'admin_activity_logs',
        [
            'actor_id' => $this->admin->id,
            'action' => 'order.cancelled',
        ]
    );
}
}