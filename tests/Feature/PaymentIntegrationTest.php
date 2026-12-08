<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\PaymentTransactionStatus;
use App\Models\Address;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Order;
use App\Models\Payment;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\OrderService;
use App\Services\OrderExpiryService;
use App\Services\PaymentService;
use App\Services\PaystackService;
use Database\Seeders\ProductSeeder;
use Database\Seeders\ShippingSeeder;
use Database\Seeders\StoreSettingsSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Mockery;
use Tests\TestCase;

class PaymentIntegrationTest extends TestCase
{
    use DatabaseMigrations;

    private User $customer;

    private Address $address;

    private Cart $cart;

    private CartItem $cartItem;

    private ProductVariant $variant;

    private Order $order;

    private PaymentService $paymentService;

    private $gateway;

    private int $originalStock;

    protected function setUp(): void
    {
        parent::setUp();

        /*
        |--------------------------------------------------------------------------
        | Seed Testing Database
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
        | Create Customer
        |--------------------------------------------------------------------------
        */

        $this->customer = User::factory()->create([
            'name' => 'VTB Payment Customer',
            'email' => 'payment@example.test',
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
            'recipient_name' => 'VTB Payment Customer',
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

        $this->originalStock =
            (int) $this->variant->stock;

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
        |
        | Only the external gateway is mocked.
        | Actual order and payment services remain active.
        |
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

        $this->paymentService = app(
            PaymentService::class
        );

        /*
        |--------------------------------------------------------------------------
        | Create Real Checkout Order
        |--------------------------------------------------------------------------
        */

        $orderService = app(
            OrderService::class
        );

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
    }

    /*
    |--------------------------------------------------------------------------
    | Initialize Payment Helper
    |--------------------------------------------------------------------------
    */

    private function initializePayment(): Payment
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

        return $this->paymentService->initializePayment(
            $this->customer,
            $this->order,
            'card',
            'http://localhost/payment/callback'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Build Successful Verification Response
    |--------------------------------------------------------------------------
    */

    private function successfulResponse(
        Payment $payment,
        array $overrides = []
    ): array {

        return array_replace([
            'provider_transaction_id' => '987654321',
            'reference' => $payment->reference,
            'provider_status' => 'success',
            'environment' => 'test',
            'merchant_account' => 'vtb-testing',
            'amount_minor' => $payment->amount_minor,
            'requested_amount_minor' => $payment->amount_minor,
            'currency' => 'NGN',
            'channel' => 'card',
            'fee_minor' => 10000,
            'paid_at' => now()->utc()->toIso8601String(),
            'is_successful' => true,
        ], $overrides);
    }

    /*
    |--------------------------------------------------------------------------
    | Verify Payment Helper
    |--------------------------------------------------------------------------
    */

    private function verifyPayment(
        Payment $payment,
        array $overrides = []
    ): Payment {

        $response = $this->successfulResponse(
            $payment,
            $overrides
        );

        $this->gateway
            ->shouldReceive('verifyTransaction')
            ->once()
            ->with($payment->reference)
            ->andReturn($response);

        return $this->paymentService->verifyPayment(
            $payment
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Assert Unconfirmed Order
    |--------------------------------------------------------------------------
    */

    private function assertOrderNotConfirmed(): void
    {
        $order = $this->order->fresh();

        $variant = $this->variant->fresh();

        $this->assertSame(
            OrderStatus::AwaitingPayment,
            $order->status
        );

        $this->assertSame(
            0,
            (int) $order->paid_minor
        );

        $this->assertSame(
            $this->originalStock,
            (int) $variant->stock
        );

        $this->assertSame(
            2,
            (int) $variant->reserved_stock
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 1: Payment Initialization
    |--------------------------------------------------------------------------
    */

    public function test_customer_can_initialize_card_payment(): void
    {
        $payment = $this->initializePayment();

        $this->assertSame(
            PaymentTransactionStatus::AwaitingPayment,
            $payment->status
        );

        $this->assertSame(
            $this->order->id,
            (int) $payment->order_id
        );

        $this->assertSame(
            $this->customer->id,
            (int) $payment->user_id
        );

        $this->assertSame(
            $this->order->total_minor,
            $payment->amount_minor
        );

        $this->assertSame(
            'paystack',
            $payment->provider
        );

        $this->assertSame(
            'test',
            $payment->environment
        );

        $this->assertSame(
            'card',
            $payment->requested_channel
        );

        $this->assertSame(
            PaymentStatus::Pending,
            $this->order->fresh()->payment_status
        );

        $this->assertNotEmpty(
            $payment->authorization_url
        );

        $this->assertDatabaseCount(
            'payments',
            1
        );

        $this->assertOrderNotConfirmed();
    }

    /*
    |--------------------------------------------------------------------------
    | Test 2: Duplicate Payment Initialization
    |--------------------------------------------------------------------------
    */

    public function test_duplicate_initialization_reuses_existing_payment(): void
    {
        $firstPayment = $this->initializePayment();

        $secondPayment =
            $this->paymentService->initializePayment(
                $this->customer,
                $this->order->fresh(),
                'card',
                'http://localhost/payment/callback'
            );

        $this->assertSame(
            $firstPayment->id,
            $secondPayment->id
        );

        $this->assertSame(
            $firstPayment->reference,
            $secondPayment->reference
        );

        $this->assertDatabaseCount(
            'payments',
            1
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 3: Successful Payment
    |--------------------------------------------------------------------------
    */

    public function test_successful_payment_confirms_order(): void
    {
        $payment = $this->initializePayment();

        $verified = $this->verifyPayment($payment);

        $order = $this->order->fresh();

        $this->assertSame(
            PaymentTransactionStatus::Successful,
            $verified->status
        );

        $this->assertTrue(
            $verified->isVerified()
        );

        $this->assertTrue(
            $verified->isApplied()
        );

        $this->assertFalse(
            $verified->isUnderReview()
        );

        $this->assertSame(
            OrderStatus::Confirmed,
            $order->status
        );

        $this->assertSame(
            PaymentStatus::Paid,
            $order->payment_status
        );

        $this->assertSame(
            $order->total_minor,
            $order->paid_minor
        );

        $this->assertNotNull(
            $order->confirmed_at
        );

        $this->assertNotNull(
            $verified->applied_at
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 4: Inventory Consumption
    |--------------------------------------------------------------------------
    */

    public function test_successful_payment_consumes_reserved_inventory(): void
    {
        $payment = $this->initializePayment();

        $this->verifyPayment($payment);

        $variant = $this->variant->fresh();

        $this->assertSame(
            $this->originalStock - 2,
            (int) $variant->stock
        );

        $this->assertSame(
            0,
            (int) $variant->reserved_stock
        );

        $this->assertDatabaseHas(
            'inventory_reservations',
            [
                'order_id' => $this->order->id,
                'product_variant_id' => $variant->id,
                'quantity' => 2,
                'status' => 'consumed',
            ]
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 5: Repeated Payment Verification
    |--------------------------------------------------------------------------
    */

    public function test_repeated_verification_does_not_consume_stock_twice(): void
    {
        $payment = $this->initializePayment();

        $firstVerification =
            $this->verifyPayment($payment);

        $secondVerification =
            $this->paymentService->verifyPayment(
                $firstVerification
            );

        $this->assertSame(
            $firstVerification->id,
            $secondVerification->id
        );

        $this->assertTrue(
            $secondVerification->isApplied()
        );

        $variant = $this->variant->fresh();

        $this->assertSame(
            $this->originalStock - 2,
            (int) $variant->stock
        );

        $this->assertSame(
            0,
            (int) $variant->reserved_stock
        );

        $this->assertDatabaseCount(
            'payments',
            1
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 6: Underpayment
    |--------------------------------------------------------------------------
    */

    public function test_underpayment_requires_manual_review(): void
    {
        $payment = $this->initializePayment();

        $verified = $this->verifyPayment(
            $payment,
            [
                'amount_minor' =>
                    $payment->amount_minor - 10000,
            ]
        );

        $this->assertTrue(
            $verified->isUnderReview()
        );

        $this->assertFalse(
            $verified->isApplied()
        );

        $this->assertNull(
            $verified->applied_at
        );

        $this->assertOrderNotConfirmed();
    }

    /*
    |--------------------------------------------------------------------------
    | Test 7: Overpayment
    |--------------------------------------------------------------------------
    */

    public function test_overpayment_requires_manual_review(): void
    {
        $payment = $this->initializePayment();

        $verified = $this->verifyPayment(
            $payment,
            [
                'amount_minor' =>
                    $payment->amount_minor + 10000,
            ]
        );

        $this->assertTrue(
            $verified->isUnderReview()
        );

        $this->assertFalse(
            $verified->isApplied()
        );

        $this->assertOrderNotConfirmed();
    }

    /*
    |--------------------------------------------------------------------------
    | Test 8: Incorrect Currency
    |--------------------------------------------------------------------------
    */

    public function test_payment_with_wrong_currency_is_not_applied(): void
    {
        $payment = $this->initializePayment();

        $verified = $this->verifyPayment(
            $payment,
            [
                'currency' => 'USD',
            ]
        );

        $this->assertTrue(
            $verified->isUnderReview()
        );

        $this->assertFalse(
            $verified->isApplied()
        );

        $this->assertOrderNotConfirmed();
    }

    /*
    |--------------------------------------------------------------------------
    | Test 9: Incorrect Reference
    |--------------------------------------------------------------------------
    */

    public function test_payment_with_wrong_reference_is_not_applied(): void
    {
        $payment = $this->initializePayment();

        $verified = $this->verifyPayment(
            $payment,
            [
                'reference' => 'incorrect-reference',
            ]
        );

        $this->assertTrue(
            $verified->isUnderReview()
        );

        $this->assertFalse(
            $verified->isApplied()
        );

        $this->assertOrderNotConfirmed();
    }

    /*
    |--------------------------------------------------------------------------
    | Test 10: Pending Payment
    |--------------------------------------------------------------------------
    */

    public function test_pending_payment_does_not_confirm_order(): void
    {
        $payment = $this->initializePayment();

        $verified = $this->verifyPayment(
            $payment,
            [
                'provider_status' => 'pending',
                'is_successful' => false,
                'paid_at' => null,
            ]
        );

        $this->assertFalse(
            $verified->isApplied()
        );

        $this->assertSame(
            'pending',
            $verified->provider_status
        );

        $this->assertOrderNotConfirmed();
    }

    /*
    |--------------------------------------------------------------------------
    | Test 11: Late Payment
    |--------------------------------------------------------------------------
    */

    public function test_payment_made_after_expiry_requires_review(): void
    {
        $payment = $this->initializePayment();

        $this->travel(31)->minutes();

        try {

            $verified = $this->verifyPayment(
                $payment
            );

            $this->assertTrue(
                $verified->isUnderReview()
            );

            $this->assertFalse(
                $verified->isApplied()
            );

            $this->assertOrderNotConfirmed();

        } finally {

            $this->travelBack();
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Test 12: Expiry With Unresolved Payment
    |--------------------------------------------------------------------------
    */

    public function test_expiry_does_not_release_unresolved_payment_inventory(): void
    {
        $payment = $this->initializePayment();

        $this->travel(31)->minutes();

        try {

            $expiryService = app(
                OrderExpiryService::class
            );

            $result = $expiryService
                ->expireUnpaidOrder(
                    $this->order->fresh()
                );

            $this->assertFalse($result);

            $this->assertFalse(
                $payment->fresh()->isApplied()
            );

            $this->assertOrderNotConfirmed();

            $this->assertDatabaseHas(
                'inventory_reservations',
                [
                    'order_id' => $this->order->id,
                    'status' => 'active',
                ]
            );

        } finally {

            $this->travelBack();
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Test 13: Payment Ownership
    |--------------------------------------------------------------------------
    */

    public function test_customer_cannot_initialize_payment_for_another_customer_order(): void
    {
        $anotherCustomer = User::factory()->create([
            'email_verified_at' => now(),
            'role' => 'customer',
            'is_active' => true,
            'security_version' => 1,
        ]);

        try {

            $this->paymentService->initializePayment(
                $anotherCustomer,
                $this->order,
                'card',
                'http://localhost/payment/callback'
            );

            $this->fail(
                'Unauthorized payment initialization was accepted.'
            );

        } catch (AuthorizationException $exception) {

            $this->assertNotEmpty(
                $exception->getMessage()
            );
        }

        $this->assertDatabaseCount(
            'payments',
            0
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 14: Payment Completed Before Expiry
    |--------------------------------------------------------------------------
    |
    | Payment was made before expiry, but verification
    | occurred after expiry.
    |
    */

    public function test_timely_payment_can_be_verified_after_expiry(): void
    {
        $payment = $this->initializePayment();

        $paidAt = now()
            ->addMinutes(5)
            ->utc()
            ->toIso8601String();

        $this->travel(31)->minutes();

        try {

            $verified = $this->verifyPayment(
                $payment,
                [
                    'paid_at' => $paidAt,
                ]
            );

            $this->assertTrue(
                $verified->isApplied()
            );

            $this->assertSame(
                PaymentStatus::Paid,
                $this->order->fresh()->payment_status
            );

            $this->assertSame(
                $this->originalStock - 2,
                (int) $this->variant->fresh()->stock
            );

        } finally {

            $this->travelBack();
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Test 15: Merchant Identity Mismatch
    |--------------------------------------------------------------------------
    */

    public function test_payment_from_wrong_merchant_is_not_applied(): void
    {
        $payment = $this->initializePayment();

        $verified = $this->verifyPayment(
            $payment,
            [
                'merchant_account' =>
                    'another-merchant',
            ]
        );

        $this->assertTrue(
            $verified->isUnderReview()
        );

        $this->assertFalse(
            $verified->isApplied()
        );

        $this->assertOrderNotConfirmed();
    }
}