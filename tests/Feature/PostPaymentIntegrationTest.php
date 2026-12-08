<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Mail\OrderConfirmationMail;
use App\Models\Address;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Order;
use App\Models\Payment;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\OrderService;
use App\Services\OrderCartCleanupService;
use App\Services\OrderConfirmationEmailService;
use App\Services\PaymentService;
use App\Services\PaystackService;
use Database\Seeders\ProductSeeder;
use Database\Seeders\ShippingSeeder;
use Database\Seeders\StoreSettingsSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Mail;
use Mockery;
use Tests\TestCase;

class PostPaymentIntegrationTest extends TestCase
{
    use DatabaseMigrations;

    private User $customer;

    private Cart $cart;

    private CartItem $cartItem;

    private ProductVariant $variant;

    private Order $order;

    private $gateway;

    private PaymentService $paymentService;

    private OrderCartCleanupService $cleanupService;

    private OrderConfirmationEmailService $emailService;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();

        /*
        |--------------------------------------------------------------------------
        | Testing Configuration
        |--------------------------------------------------------------------------
        */

        config([
            'checkout.reservation_minutes' => 30,
            'checkout.currency' => 'NGN',
        ]);

        $this->seed([
            StoreSettingsSeeder::class,
            ShippingSeeder::class,
            ProductSeeder::class,
        ]);

        /*
        |--------------------------------------------------------------------------
        | Create Customer
        |--------------------------------------------------------------------------
        */

        $this->customer = User::factory()->create([
            'name' => 'VTB Post Payment Customer',
            'email' => 'postpayment@example.test',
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

        $address = new Address();

        $address->forceFill([
            'user_id' => $this->customer->id,
            'label' => 'Home',
            'recipient_name' => 'VTB Post Payment Customer',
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
        | Select Product Variant
        |--------------------------------------------------------------------------
        */

        $this->variant = ProductVariant::query()
            ->where('is_active', true)
            ->where('stock', '>=', 5)
            ->where('reserved_stock', 0)
            ->orderBy('id')
            ->firstOrFail();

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

        /*
        |--------------------------------------------------------------------------
        | Mock Paystack Gateway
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
        | Resolve Actual Application Services
        |--------------------------------------------------------------------------
        */

        $this->paymentService = app(
            PaymentService::class
        );

        $this->cleanupService = app(
            OrderCartCleanupService::class
        );

        $this->emailService = app(
            OrderConfirmationEmailService::class
        );

        /*
        |--------------------------------------------------------------------------
        | Create Real Order
        |--------------------------------------------------------------------------
        */

        $orderService = app(
            OrderService::class
        );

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
    | Complete Payment Helper
    |--------------------------------------------------------------------------
    */

    private function completePayment(): Payment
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
                        'vtb-post-payment-test',

                    'provider_status' => 'initialized',

                    'environment' => 'test',

                    'merchant_account' => 'vtb-testing',
                ];
            });

        $payment = $this->paymentService
            ->initializePayment(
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
                'provider_transaction_id' =>
                    '987654321',

                'reference' => $payment->reference,

                'provider_status' => 'success',

                'environment' => 'test',

                'merchant_account' => 'vtb-testing',

                'amount_minor' =>
                    $payment->amount_minor,

                'requested_amount_minor' =>
                    $payment->amount_minor,

                'currency' => 'NGN',

                'channel' => 'card',

                'fee_minor' => 10000,

                'paid_at' =>
                    now()->utc()->toIso8601String(),

                'is_successful' => true,
            ]);

        $verified = $this->paymentService
            ->verifyPayment($payment);

        $this->order->refresh();

        $this->assertTrue(
            $verified->isApplied()
        );

        $this->assertSame(
            PaymentStatus::Paid,
            $this->order->payment_status
        );

        $this->assertSame(
            OrderStatus::Confirmed,
            $this->order->status
        );

        return $verified;
    }

    /*
    |--------------------------------------------------------------------------
    | Add Another Product Helper
    |--------------------------------------------------------------------------
    */

    private function addAnotherProduct(): CartItem
    {
        $anotherVariant = ProductVariant::query()
            ->where('id', '!=', $this->variant->id)
            ->where('is_active', true)
            ->where('stock', '>=', 5)
            ->firstOrFail();

        $item = new CartItem();

        $item->forceFill([
            'cart_id' => $this->cart->id,
            'product_variant_id' => $anotherVariant->id,
            'quantity' => 1,
        ])->saveOrFail();

        return $item;
    }

    /*
    |--------------------------------------------------------------------------
    | Test 1: Unpaid Order Cannot Clean Cart
    |--------------------------------------------------------------------------
    */

    public function test_unpaid_order_does_not_clean_cart(): void
    {
        $result = $this->cleanupService->clean(
            $this->order
        );

        $this->assertFalse($result);

        $this->assertDatabaseHas('cart_items', [
            'id' => $this->cartItem->id,
            'quantity' => 2,
        ]);

        $this->assertNull(
            $this->order->fresh()->cart_cleaned_at
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 2: Purchased Products Removed
    |--------------------------------------------------------------------------
    */

    public function test_paid_order_removes_purchased_cart_items(): void
    {
        $this->completePayment();

        $result = $this->cleanupService->clean(
            $this->order
        );

        $this->assertTrue($result);

        $this->assertDatabaseMissing('cart_items', [
            'id' => $this->cartItem->id,
        ]);

        $this->assertNotNull(
            $this->order->fresh()->cart_cleaned_at
        );

        $this->assertDatabaseHas('carts', [
            'id' => $this->cart->id,
            'user_id' => $this->customer->id,
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Test 3: Preserve Additional Products
    |--------------------------------------------------------------------------
    */

    public function test_cart_cleanup_preserves_other_products(): void
    {
        $anotherItem = $this->addAnotherProduct();

        $this->completePayment();

        $result = $this->cleanupService->clean(
            $this->order
        );

        $this->assertTrue($result);

        $this->assertDatabaseMissing('cart_items', [
            'id' => $this->cartItem->id,
        ]);

        $this->assertDatabaseHas('cart_items', [
            'id' => $anotherItem->id,
            'quantity' => 1,
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Test 4: Preserve Additional Quantities
    |--------------------------------------------------------------------------
    */

    public function test_cart_cleanup_preserves_additional_quantity(): void
    {
        /*
         * Customer originally purchased two items.
         * Customer subsequently adds two more.
         */

        $this->cartItem->forceFill([
            'quantity' => 4,
        ])->saveOrFail();

        $this->completePayment();

        $result = $this->cleanupService->clean(
            $this->order
        );

        $this->assertTrue($result);

        $this->assertDatabaseHas('cart_items', [
            'id' => $this->cartItem->id,
            'quantity' => 2,
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Test 5: Repeated Cleanup
    |--------------------------------------------------------------------------
    */

    public function test_repeated_cleanup_does_not_remove_quantity_twice(): void
    {
        $this->cartItem->forceFill([
            'quantity' => 4,
        ])->saveOrFail();

        $this->completePayment();

        $this->cleanupService->clean(
            $this->order
        );

        $firstCleanupAt = $this->order
            ->fresh()
            ->cart_cleaned_at
            ->getTimestamp();

        $this->cleanupService->clean(
            $this->order->fresh()
        );

        $this->assertDatabaseHas('cart_items', [
            'id' => $this->cartItem->id,
            'quantity' => 2,
        ]);

        $this->assertSame(
            $firstCleanupAt,
            $this->order
                ->fresh()
                ->cart_cleaned_at
                ->getTimestamp()
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 6: Removed And Re-added Product
    |--------------------------------------------------------------------------
    */

    public function test_cleanup_preserves_readded_product(): void
    {
        $originalItemId = $this->cartItem->id;

        $this->cartItem->delete();

        $newItem = new CartItem();

        $newItem->forceFill([
            'cart_id' => $this->cart->id,
            'product_variant_id' => $this->variant->id,
            'quantity' => 3,
        ])->saveOrFail();

        $this->assertNotSame(
            $originalItemId,
            $newItem->id
        );

        $this->completePayment();

        $result = $this->cleanupService->clean(
            $this->order
        );

        $this->assertTrue($result);

        $this->assertDatabaseHas('cart_items', [
            'id' => $newItem->id,
            'quantity' => 3,
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Test 7: Shopping Bag Already Empty
    |--------------------------------------------------------------------------
    */

    public function test_cleanup_succeeds_when_purchased_item_is_already_removed(): void
    {
        $this->cartItem->delete();

        $this->completePayment();

        $result = $this->cleanupService->clean(
            $this->order
        );

        $this->assertTrue($result);

        $this->assertNotNull(
            $this->order->fresh()->cart_cleaned_at
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 8: Missing Historical Cart Snapshot
    |--------------------------------------------------------------------------
    */

    public function test_order_without_cart_snapshot_does_not_remove_cart_items(): void
    {
        $this->completePayment();

        $this->order->forceFill([
            'cart_snapshot' => null,
        ])->saveOrFail();

        $result = $this->cleanupService->clean(
            $this->order
        );

        $this->assertFalse($result);

        $this->assertDatabaseHas('cart_items', [
            'id' => $this->cartItem->id,
            'quantity' => 2,
        ]);

        $this->assertNull(
            $this->order->fresh()->cart_cleaned_at
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 9: Unpaid Order Cannot Send Email
    |--------------------------------------------------------------------------
    */

    public function test_unpaid_order_does_not_send_confirmation_email(): void
    {
        $result = $this->emailService->send(
            $this->order
        );

        $this->assertFalse($result);

        Mail::assertNothingSent();

        $this->assertNull(
            $this->order
                ->fresh()
                ->confirmation_email_sent_at
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 10: Successful Confirmation Email
    |--------------------------------------------------------------------------
    */

    public function test_paid_order_sends_confirmation_email(): void
    {
        $this->completePayment();

        $result = $this->emailService->send(
            $this->order
        );

        $this->assertTrue($result);

        Mail::assertSent(
            OrderConfirmationMail::class,
            function (OrderConfirmationMail $mail) {

                return $mail->hasTo(
                    $this->customer->email
                ) && $mail->order->id === $this->order->id;
            }
        );

        Mail::assertSentCount(1);

        $order = $this->order->fresh();

        $this->assertNotNull(
            $order->confirmation_email_sent_at
        );

        $this->assertNull(
            $order->confirmation_email_claimed_at
        );

        $this->assertSame(
            1,
            (int) $order->confirmation_email_attempts
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 11: Duplicate Confirmation Email Prevention
    |--------------------------------------------------------------------------
    */

    public function test_confirmation_email_is_not_sent_twice(): void
    {
        $this->completePayment();

        $this->emailService->send(
            $this->order
        );

        $sentAt = $this->order
            ->fresh()
            ->confirmation_email_sent_at
            ->getTimestamp();

        $this->emailService->send(
            $this->order->fresh()
        );

        Mail::assertSentCount(1);

        $this->assertSame(
            $sentAt,
            $this->order
                ->fresh()
                ->confirmation_email_sent_at
                ->getTimestamp()
        );

        $this->assertSame(
            1,
            (int) $this->order
                ->fresh()
                ->confirmation_email_attempts
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 12: Active Email Processing Claim
    |--------------------------------------------------------------------------
    */

    public function test_active_email_claim_prevents_duplicate_processing(): void
    {
        $this->completePayment();

        $this->order->forceFill([
            'confirmation_email_claimed_at' => now(),
            'confirmation_email_attempts' => 1,
        ])->saveOrFail();

        $result = $this->emailService->send(
            $this->order
        );

        $this->assertFalse($result);

        Mail::assertNothingSent();

        $this->assertNull(
            $this->order
                ->fresh()
                ->confirmation_email_sent_at
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 13: Recover Stale Email Claim
    |--------------------------------------------------------------------------
    */

    public function test_stale_email_claim_can_be_recovered(): void
    {
        $this->completePayment();

        $this->order->forceFill([
            'confirmation_email_claimed_at' =>
                now()->subMinutes(20),

            'confirmation_email_attempts' => 1,
        ])->saveOrFail();

        $result = $this->emailService->send(
            $this->order
        );

        $this->assertTrue($result);

        Mail::assertSentCount(1);

        $this->assertNotNull(
            $this->order
                ->fresh()
                ->confirmation_email_sent_at
        );

        $this->assertSame(
            2,
            (int) $this->order
                ->fresh()
                ->confirmation_email_attempts
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 14: Respect Email Retry Delay
    |--------------------------------------------------------------------------
    */

    public function test_email_retry_waits_until_scheduled_time(): void
    {
        $this->completePayment();

        $this->order->forceFill([
            'confirmation_email_attempts' => 1,

            'confirmation_email_next_attempt_at' =>
                now()->addMinutes(15),
        ])->saveOrFail();

        $result = $this->emailService->send(
            $this->order
        );

        $this->assertFalse($result);

        Mail::assertNothingSent();

        $this->assertSame(
            1,
            (int) $this->order
                ->fresh()
                ->confirmation_email_attempts
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 15: Retry Email When Due
    |--------------------------------------------------------------------------
    */

    public function test_due_confirmation_email_is_retried(): void
    {
        $this->completePayment();

        $this->order->forceFill([
            'confirmation_email_attempts' => 1,

            'confirmation_email_next_attempt_at' =>
                now()->subMinute(),

            'confirmation_email_error' =>
                'Previous email delivery failed.',
        ])->saveOrFail();

        $result = $this->emailService->send(
            $this->order
        );

        $this->assertTrue($result);

        Mail::assertSentCount(1);

        $order = $this->order->fresh();

        $this->assertNotNull(
            $order->confirmation_email_sent_at
        );

        $this->assertNull(
            $order->confirmation_email_error
        );

        $this->assertNull(
            $order->confirmation_email_next_attempt_at
        );

        $this->assertSame(
            2,
            (int) $order->confirmation_email_attempts
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 16: Maximum Email Attempts
    |--------------------------------------------------------------------------
    */

    public function test_email_stops_after_maximum_attempts(): void
    {
        $this->completePayment();

        $this->order->forceFill([
            'confirmation_email_attempts' => 5,

            'confirmation_email_next_attempt_at' =>
                now()->subMinute(),
        ])->saveOrFail();

        $result = $this->emailService->send(
            $this->order
        );

        $this->assertFalse($result);

        Mail::assertNothingSent();

        $this->assertSame(
            5,
            (int) $this->order
                ->fresh()
                ->confirmation_email_attempts
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 17: Paid Status Without Applied Payment
    |--------------------------------------------------------------------------
    */

    public function test_paid_order_without_applied_payment_cannot_be_processed(): void
    {
        $this->order->forceFill([
            'status' => OrderStatus::Confirmed,
            'payment_status' => PaymentStatus::Paid,
            'paid_minor' => $this->order->total_minor,
            'paid_at' => now(),
            'confirmed_at' => now(),
        ])->saveOrFail();

        $cleanupResult = $this->cleanupService->clean(
            $this->order
        );

        $emailResult = $this->emailService->send(
            $this->order
        );

        $this->assertFalse($cleanupResult);

        $this->assertFalse($emailResult);

        Mail::assertNothingSent();

        $this->assertDatabaseHas('cart_items', [
            'id' => $this->cartItem->id,
            'quantity' => 2,
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Test 18: Background Processing Command
    |--------------------------------------------------------------------------
    */

    public function test_background_command_processes_confirmed_order(): void
    {
        $this->completePayment();

        $this->artisan(
            'orders:process-confirmed',
            [
                '--limit' => 20,
            ]
        )->assertExitCode(0);

        $order = $this->order->fresh();

        $this->assertNotNull(
            $order->cart_cleaned_at
        );

        $this->assertNotNull(
            $order->confirmation_email_sent_at
        );

        $this->assertDatabaseMissing('cart_items', [
            'id' => $this->cartItem->id,
        ]);

        Mail::assertSentCount(1);
    }

    /*
    |--------------------------------------------------------------------------
    | Test 19: Repeated Background Processing
    |--------------------------------------------------------------------------
    */

    public function test_repeated_background_command_does_not_duplicate_operations(): void
    {
        $this->cartItem->forceFill([
            'quantity' => 4,
        ])->saveOrFail();

        $this->completePayment();

        $this->artisan(
            'orders:process-confirmed',
            [
                '--limit' => 20,
            ]
        )->assertExitCode(0);

        $this->artisan(
            'orders:process-confirmed',
            [
                '--limit' => 20,
            ]
        )->assertExitCode(0);

        $this->assertDatabaseHas('cart_items', [
            'id' => $this->cartItem->id,
            'quantity' => 2,
        ]);

        Mail::assertSentCount(1);

        $this->assertSame(
            1,
            (int) $this->order
                ->fresh()
                ->confirmation_email_attempts
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 20: Background Command Ignores Unpaid Orders
    |--------------------------------------------------------------------------
    */

    public function test_background_command_ignores_unpaid_orders(): void
    {
        $this->artisan(
            'orders:process-confirmed',
            [
                '--limit' => 20,
            ]
        )->assertExitCode(0);

        $order = $this->order->fresh();

        $this->assertNull(
            $order->cart_cleaned_at
        );

        $this->assertNull(
            $order->confirmation_email_sent_at
        );

        $this->assertDatabaseHas('cart_items', [
            'id' => $this->cartItem->id,
            'quantity' => 2,
        ]);

        Mail::assertNothingSent();
    }


        /*
    |--------------------------------------------------------------------------
    | Test 21: Checkout Blocked While Cleanup Is Pending
    |--------------------------------------------------------------------------
    */

    public function test_checkout_preview_is_blocked_while_cleanup_is_pending(): void
    {
        $this->completePayment();

        $this->assertNull(
            $this->order->fresh()->cart_cleaned_at
        );

        $address = Address::query()
            ->where('user_id', $this->customer->id)
            ->firstOrFail();

        try {

            app(OrderService::class)->preview(
                $this->customer,
                $address->id
            );

            $this->fail(
                'Checkout should be blocked while cleanup is pending.'
            );

        } catch (
            \Illuminate\Validation\ValidationException $exception
        ) {

            $this->assertArrayHasKey(
                'checkout',
                $exception->errors()
            );

            $this->assertStringContainsString(
                'updating your shopping bag',
                $exception->errors()['checkout'][0]
            );
        }

        $this->assertDatabaseHas('cart_items', [
            'id' => $this->cartItem->id,
            'quantity' => 2,
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Test 22: Checkout Allowed After Cleanup
    |--------------------------------------------------------------------------
    */

    public function test_checkout_is_allowed_after_previous_cleanup(): void
    {
        $anotherItem = $this->addAnotherProduct();

        $this->completePayment();

        $this->assertTrue(
            $this->cleanupService->clean($this->order)
        );

        $address = Address::query()
            ->where('user_id', $this->customer->id)
            ->firstOrFail();

        $service = app(OrderService::class);

        $preview = $service->preview(
            $this->customer,
            $address->id
        );

        $this->assertArrayHasKey(
            'checkout_token',
            $preview
        );

        $this->assertArrayHasKey(
            'checkout_fingerprint',
            $preview
        );

        $newOrder = $service->createOrder(
            $this->customer,
            $address->id,
            $preview['checkout_token'],
            $preview['checkout_fingerprint']
        );

        $this->assertNotSame(
            $this->order->id,
            $newOrder->id
        );

        $this->assertSame(
            OrderStatus::AwaitingPayment,
            $newOrder->status
        );

        $this->assertDatabaseHas('order_items', [
            'order_id' => $newOrder->id,
            'product_variant_id' =>
                $anotherItem->product_variant_id,
            'quantity' => 1,
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Test 23: Customer Isolation
    |--------------------------------------------------------------------------
    */

    public function test_another_customers_pending_cleanup_does_not_block_checkout(): void
    {
        $this->completePayment();

        $anotherCustomer = User::factory()->create([
            'email_verified_at' => now(),
            'role' => 'customer',
            'is_active' => true,
            'security_version' => 1,
        ]);

        $originalAddress = Address::query()
            ->where('user_id', $this->customer->id)
            ->firstOrFail();

       $address = $originalAddress->replicate(['default_owner_id']);

        $address->forceFill([
            'user_id' => $anotherCustomer->id,
        ])->saveOrFail();

        $cart = new Cart();

        $cart->forceFill([
            'user_id' => $anotherCustomer->id,
        ])->saveOrFail();

        $item = new CartItem();

        $item->forceFill([
            'cart_id' => $cart->id,
            'product_variant_id' => $this->variant->id,
            'quantity' => 1,
        ])->saveOrFail();

        $preview = app(OrderService::class)->preview(
            $anotherCustomer,
            $address->id
        );

        $this->assertArrayHasKey(
            'checkout_token',
            $preview
        );

        $this->assertNull(
            $this->order->fresh()->cart_cleaned_at
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 24: Historical Order Without Snapshot
    |--------------------------------------------------------------------------
    */

    public function test_historical_order_without_snapshot_does_not_block_checkout(): void
    {
        $this->completePayment();

        $this->order->forceFill([
            'cart_snapshot' => null,
        ])->saveOrFail();

        $address = Address::query()
            ->where('user_id', $this->customer->id)
            ->firstOrFail();

        $preview = app(OrderService::class)->preview(
            $this->customer,
            $address->id
        );

        $this->assertArrayHasKey(
            'checkout_token',
            $preview
        );

        $this->assertDatabaseHas('cart_items', [
            'id' => $this->cartItem->id,
            'quantity' => 2,
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Test 25: Original Checkout Token Remains Idempotent
    |--------------------------------------------------------------------------
    */

    public function test_original_checkout_token_returns_paid_order_while_cleanup_is_pending(): void
    {
        $this->completePayment();

        $address = Address::query()
            ->where('user_id', $this->customer->id)
            ->firstOrFail();

        $originalOrder = $this->order->fresh();

        $orderCount = Order::query()->count();

        $returnedOrder = app(OrderService::class)
            ->createOrder(
                $this->customer,
                $address->id,
                $originalOrder->checkout_token,
                $originalOrder->checkout_fingerprint
            );

        $this->assertSame(
            $originalOrder->id,
            $returnedOrder->id
        );

        $this->assertSame(
            PaymentStatus::Paid,
            $returnedOrder->payment_status
        );

        $this->assertSame(
            $orderCount,
            Order::query()->count()
        );

        $this->assertNull(
            $returnedOrder->cart_cleaned_at
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 26: Direct Order Creation Cannot Bypass Cleanup Guard
    |--------------------------------------------------------------------------
    */

    public function test_order_creation_is_blocked_while_cleanup_is_pending(): void
    {
        $this->completePayment();

        $address = Address::query()
            ->where('user_id', $this->customer->id)
            ->firstOrFail();

        $orderCount = Order::query()->count();

        $newToken = (string)
            \Illuminate\Support\Str::uuid();

        try {

            app(OrderService::class)->createOrder(
                $this->customer,
                $address->id,
                $newToken,
                $this->order->checkout_fingerprint
            );

            $this->fail(
                'Order creation should be blocked.'
            );

        } catch (
            \Illuminate\Validation\ValidationException $exception
        ) {

            $this->assertArrayHasKey(
                'checkout',
                $exception->errors()
            );

            $this->assertStringContainsString(
                'updating your shopping bag',
                $exception->errors()['checkout'][0]
            );
        }

        $this->assertSame(
            $orderCount,
            Order::query()->count()
        );

        $this->assertDatabaseMissing('orders', [
            'checkout_token' => $newToken,
        ]);

        $this->assertDatabaseHas('cart_items', [
            'id' => $this->cartItem->id,
            'quantity' => 2,
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Test 27: Same-Row Quantity Removal And Readdition
    |--------------------------------------------------------------------------
    */

    public function test_cleanup_preserves_quantities_removed_and_readded_on_same_cart_item(): void
    {
        $snapshot = $this->order->cart_snapshot;

        $this->assertSame(
            2,
            $snapshot['version']
        );

        $this->assertSame(
            0,
            $snapshot['items'][0]['removed_quantity_total']
        );

        /*
         * Originally purchased: 2
         * Customer removes: 1
         * Customer adds: 3
         *
         * Current quantity: 4
         * Purchased quantity remaining: 1
         * Expected preserved quantity: 3
         */

        $this->cartItem->refresh();

        $this->cartItem->forceFill([
            'quantity' => 1,
        ])->saveOrFail();

        $this->cartItem->refresh();

        $this->cartItem->forceFill([
            'quantity' => 4,
        ])->saveOrFail();

        $this->cartItem->refresh();

        $this->assertSame(
            1,
            (int) $this->cartItem->removed_quantity_total
        );

        $this->completePayment();

        $this->assertTrue(
            $this->cleanupService->clean($this->order)
        );

        $this->assertDatabaseHas('cart_items', [
            'id' => $this->cartItem->id,
            'quantity' => 3,
            'removed_quantity_total' => 2,
        ]);

        $this->assertNotNull(
            $this->order->fresh()->cart_cleaned_at
        );

        $this->assertSame(
            2,
            (int) $this->order->items()->sum('quantity')
        );

        /*
         * Repeated cleanup must not remove new quantities.
         */

        $this->assertTrue(
            $this->cleanupService->clean(
                $this->order->fresh()
            )
        );

        $this->assertDatabaseHas('cart_items', [
            'id' => $this->cartItem->id,
            'quantity' => 3,
            'removed_quantity_total' => 2,
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Test 28: Historical Version 1 Snapshot Compatibility
    |--------------------------------------------------------------------------
    */

    public function test_legacy_snapshot_preserves_current_shopping_bag(): void
    {
        $this->completePayment();

        $snapshot = $this->order->cart_snapshot;

        $snapshot['version'] = 1;

        foreach ($snapshot['items'] as &$item) {

            unset($item['removed_quantity_total']);
        }

        unset($item);

        $this->order->forceFill([
            'cart_snapshot' => $snapshot,
        ])->saveOrFail();

        $this->cartItem->refresh();

        $this->cartItem->forceFill([
            'quantity' => 4,
        ])->saveOrFail();

        $this->assertTrue(
            $this->cleanupService->clean($this->order)
        );

        $this->assertDatabaseHas('cart_items', [
            'id' => $this->cartItem->id,
            'quantity' => 4,
        ]);

        $this->assertNotNull(
            $this->order->fresh()->cart_cleaned_at
        );

        $address = Address::query()
            ->where('user_id', $this->customer->id)
            ->firstOrFail();

        $preview = app(OrderService::class)->preview(
            $this->customer,
            $address->id
        );

        $this->assertArrayHasKey(
            'checkout_token',
            $preview
        );
    }
}


