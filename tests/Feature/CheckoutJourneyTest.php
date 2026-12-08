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
use App\Services\PaystackService;
use Database\Seeders\ProductSeeder;
use Database\Seeders\ShippingSeeder;
use Database\Seeders\StoreSettingsSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Mail;
use Mockery;
use Tests\TestCase;

class CheckoutJourneyTest extends TestCase
{
    use DatabaseMigrations;

    private User $customer;

    private Address $address;

    private Cart $cart;

    private CartItem $cartItem;

    private ProductVariant $variant;

    private int $originalStock;

    private $gateway;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        Mail::fake();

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
            'name' => 'VTB Journey Customer',
            'email' => 'journey@example.test',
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
            'recipient_name' => 'VTB Journey Customer',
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
        | Prepare Shopping Bag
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

        $this->gateway
            ->shouldReceive('isTestMode')
            ->andReturn(true);

        $this->app->instance(
            PaystackService::class,
            $this->gateway
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Authenticate Customer With Valid Security Session
    |--------------------------------------------------------------------------
    */

    private function loginCustomer(
        ?User $customer = null
    ): void {

        $customer ??= $this->customer;

        $this->actingAs($customer, 'web');

        $this->withSession([
            'security_version' =>
                (int) $customer->security_version,

            'security_user_id' =>
                $customer->getAuthIdentifier(),
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Generate Checkout Preview
    |--------------------------------------------------------------------------
    */

    private function createPreview(): array
    {
        $response = $this->postJson(
            route('checkout.preview'),
            [
                'address_id' => $this->address->id,
            ]
        );

        $response
            ->assertOk()
            ->assertJson([
                'success' => true,
            ])
            ->assertJsonStructure([
                'success',
                'checkout' => [
                    'checkout_token',
                    'checkout_fingerprint',
                ],
                'server_time',
            ]);

        $token = $response->json(
            'checkout.checkout_token'
        );

        $fingerprint = $response->json(
            'checkout.checkout_fingerprint'
        );

        $quote = session('vtb_checkout_quote');

        $this->assertIsArray($quote);

        $this->assertIsString($token);

        $this->assertIsString($fingerprint);

        $this->assertSame(
            $token,
            $quote['token']
        );

        $this->assertSame(
            $fingerprint,
            $quote['fingerprint']
        );

        $this->assertSame(
            (int) $this->customer->id,
            (int) $quote['user_id']
        );

        return [
            'address_id' => $this->address->id,
            'checkout_token' => $token,
            'checkout_fingerprint' => $fingerprint,
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Create Order Through HTTP
    |--------------------------------------------------------------------------
    */

    private function createOrder(): Order
    {
        $preview = $this->createPreview();

        $response = $this->post(
            route('checkout.store'),
            $preview
        );

        $response->assertSessionHasNoErrors();

        $order = Order::query()
            ->where('user_id', $this->customer->id)
            ->latest('id')
            ->firstOrFail();

        $response->assertRedirect(
            route(
                'checkout.payment',
                $order->public_id
            )
        );

        $this->assertSame(
            OrderStatus::AwaitingPayment,
            $order->status
        );

        return $order;
    }

    /*
    |--------------------------------------------------------------------------
    | Initialize Payment Through HTTP
    |--------------------------------------------------------------------------
    */

    private function initializePayment(
        Order $order
    ): Payment {

        $this->gateway
            ->shouldReceive('initializeCardPayment')
            ->once()
            ->andReturnUsing(function (
                $email,
                $amountMinor,
                $reference,
                $callbackUrl
            ) use ($order) {

                $this->assertSame(
                    $this->customer->email,
                    $email
                );

                $this->assertSame(
                    (int) $order->total_minor,
                    (int) $amountMinor
                );

                $this->assertSame(
                    rtrim(config('app.url'), '/')
                        . '/payment/callback',
                    $callbackUrl
                );

                return [
                    'reference' => $reference,

                    'authorization_url' =>
                        'https://checkout.paystack.com/vtb-test',

                    'access_code' =>
                        'vtb-journey-test',

                    'provider_status' =>
                        'initialized',

                    'environment' => 'test',

                    'merchant_account' =>
                        'vtb-testing',
                ];
            });

        $response = $this->post(
            route(
                'checkout.payment.initialize',
                $order->public_id
            ),
            [
                'channel' => 'card',
            ]
        );

        $response->assertSessionHasNoErrors();

        $response->assertRedirect(
            'https://checkout.paystack.com/vtb-test'
        );

        return Payment::query()
            ->where('order_id', $order->id)
            ->latest('id')
            ->firstOrFail();
    }

    /*
    |--------------------------------------------------------------------------
    | Verify Payment Through HTTP
    |--------------------------------------------------------------------------
    */

    private function verifyPayment(
        Order $order,
        Payment $payment
    ): void {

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

                'merchant_account' =>
                    'vtb-testing',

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

        $this->postJson(
            route(
                'checkout.payment.verify',
                $order->public_id
            )
        )
            ->assertOk()
            ->assertJson([
                'success' => true,
                'confirmed' => true,
                'payment_applied' => true,
            ]);

        $this->assertTrue(
            $payment->fresh()->isApplied()
        );

        $this->assertSame(
            PaymentStatus::Paid,
            $order->fresh()->payment_status
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Create Another Customer
    |--------------------------------------------------------------------------
    */

    private function anotherCustomer(): User
    {
        return User::factory()->create([
            'email_verified_at' => now(),
            'role' => 'customer',
            'is_active' => true,
            'security_version' => 1,
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Test 1: Guest Protection
    |--------------------------------------------------------------------------
    */

    public function test_guest_cannot_access_checkout(): void
    {
        $this->get(
            route('checkout.index')
        )->assertRedirect(
            route('login')
        );

        $this->postJson(
            route('checkout.preview'),
            [
                'address_id' => $this->address->id,
            ]
        )->assertUnauthorized();

        $this->assertDatabaseCount('orders', 0);
    }

    /*
    |--------------------------------------------------------------------------
    | Test 2: Unverified Customer
    |--------------------------------------------------------------------------
    */

    public function test_unverified_customer_cannot_checkout(): void
    {
        $this->customer->forceFill([
            'email_verified_at' => null,
        ])->saveOrFail();

        $this->loginCustomer();

        $this->postJson(
            route('checkout.preview'),
            [
                'address_id' => $this->address->id,
            ]
        )->assertForbidden();

        $this->assertDatabaseCount('orders', 0);
    }

    /*
    |--------------------------------------------------------------------------
    | Test 3: Checkout Page
    |--------------------------------------------------------------------------
    */

    public function test_customer_can_view_checkout_page(): void
    {
        $this->loginCustomer();

        $this->get(
            route('checkout.index')
        )
            ->assertOk()
            ->assertViewIs('checkout.index');
    }

    /*
    |--------------------------------------------------------------------------
    | Test 4: Checkout Preview
    |--------------------------------------------------------------------------
    */

    public function test_customer_can_generate_checkout_preview(): void
    {
        $this->loginCustomer();

        $preview = $this->createPreview();

        $this->assertNotEmpty(
            $preview['checkout_token']
        );

        $this->assertSame(
            64,
            strlen($preview['checkout_fingerprint'])
        );

        $this->assertDatabaseCount('orders', 0);

        $this->assertSame(
            0,
            (int) $this->variant->fresh()->reserved_stock
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 5: Order Creation
    |--------------------------------------------------------------------------
    */

    public function test_customer_can_create_order_through_checkout(): void
    {
        $this->loginCustomer();

        $order = $this->createOrder();

        $this->assertSame(
            (int) $this->customer->id,
            (int) $order->user_id
        );

        $this->assertSame(
            PaymentStatus::Unpaid,
            $order->payment_status
        );

        $this->assertSame(
            2,
            (int) $this->variant->fresh()->reserved_stock
        );

        $this->assertDatabaseCount('orders', 1);
    }

    /*
    |--------------------------------------------------------------------------
    | Test 6: Payment Page
    |--------------------------------------------------------------------------
    */

    public function test_customer_can_view_order_payment_page(): void
    {
        $this->loginCustomer();

        $order = $this->createOrder();

        $this->get(
            route('checkout.payment', $order->public_id)
        )
            ->assertOk()
            ->assertViewIs('checkout.payment');
    }

    /*
    |--------------------------------------------------------------------------
    | Test 7: Payment Initialization
    |--------------------------------------------------------------------------
    */

    public function test_customer_can_start_payment_through_checkout(): void
    {
        $this->loginCustomer();

        $order = $this->createOrder();

        $payment = $this->initializePayment($order);

        $this->assertSame(
            (int) $order->id,
            (int) $payment->order_id
        );

        $this->assertSame(
            (int) $order->total_minor,
            (int) $payment->amount_minor
        );

        $this->assertSame(
            PaymentStatus::Pending,
            $order->fresh()->payment_status
        );

        $this->assertDatabaseCount('payments', 1);
    }

    /*
    |--------------------------------------------------------------------------
    | Test 8: Payment Callback
    |--------------------------------------------------------------------------
    */

    public function test_payment_callback_redirects_to_processing_page(): void
    {
        $this->loginCustomer();

        $order = $this->createOrder();

        $payment = $this->initializePayment($order);

        $this->get(
            route('payment.callback', [
                'reference' => $payment->reference,
                'trxref' => $payment->reference,
            ])
        )->assertRedirect(
            route(
                'checkout.processing',
                $order->public_id
            )
        );

        $this->assertFalse(
            $payment->fresh()->isApplied()
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 9: Processing Page
    |--------------------------------------------------------------------------
    */

    public function test_customer_can_view_payment_processing_page(): void
    {
        $this->loginCustomer();

        $order = $this->createOrder();

        $this->initializePayment($order);

        $this->get(
            route('checkout.processing', $order->public_id)
        )
            ->assertOk()
            ->assertViewIs('checkout.processing');
    }

    /*
    |--------------------------------------------------------------------------
    | Test 10: Pending Payment Status
    |--------------------------------------------------------------------------
    */

    public function test_payment_status_does_not_confirm_unverified_payment(): void
    {
        $this->loginCustomer();

        $order = $this->createOrder();

        $payment = $this->initializePayment($order);

        $this->getJson(
            route(
                'checkout.payment.status',
                $order->public_id
            )
        )
            ->assertOk()
            ->assertJson([
                'confirmed' => false,
                'payment_applied' => false,
            ]);

        $this->assertFalse(
            $payment->fresh()->isApplied()
        );

        $this->assertSame(
            $this->originalStock,
            (int) $this->variant->fresh()->stock
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 11: Unpaid Confirmation Page
    |--------------------------------------------------------------------------
    */

    public function test_unpaid_customer_cannot_view_order_confirmation(): void
    {
        $this->loginCustomer();

        $order = $this->createOrder();

        $this->get(
            route('checkout.confirmation', $order->public_id)
        )->assertRedirect(
            route('checkout.payment', $order->public_id)
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 12: Order Ownership
    |--------------------------------------------------------------------------
    */

    public function test_customer_cannot_access_another_customers_order(): void
    {
        $this->loginCustomer();

        $order = $this->createOrder();

        $this->loginCustomer(
            $this->anotherCustomer()
        );

        $routes = [
            'checkout.payment',
            'checkout.processing',
            'checkout.payment.status',
            'checkout.confirmation',
        ];

        foreach ($routes as $route) {

            $response = $this->getJson(
                route($route, $order->public_id)
            );

            $this->assertContains(
                $response->getStatusCode(),
                [403, 404]
            );
        }

        $response = $this->postJson(
            route(
                'checkout.payment.verify',
                $order->public_id
            )
        );

        $this->assertContains(
            $response->getStatusCode(),
            [403, 404]
        );

        $response = $this->postJson(
            route(
                'checkout.payment.initialize',
                $order->public_id
            ),
            [
                'channel' => 'card',
            ]
        );

        $this->assertContains(
            $response->getStatusCode(),
            [403, 404]
        );

        $this->assertDatabaseCount('payments', 0);
    }

    /*
    |--------------------------------------------------------------------------
    | Test 13: Successful Payment Verification
    |--------------------------------------------------------------------------
    */

    public function test_customer_can_verify_successful_payment(): void
    {
        $this->loginCustomer();

        $order = $this->createOrder();

        $payment = $this->initializePayment($order);

        $this->verifyPayment($order, $payment);

        $this->getJson(
            route(
                'checkout.payment.status',
                $order->public_id
            )
        )
            ->assertOk()
            ->assertJson([
                'confirmed' => true,
                'payment_applied' => true,
            ]);

        $this->assertSame(
            OrderStatus::Confirmed,
            $order->fresh()->status
        );

        $this->assertSame(
            $this->originalStock - 2,
            (int) $this->variant->fresh()->stock
        );

        $this->assertSame(
            0,
            (int) $this->variant->fresh()->reserved_stock
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 14: Confirmation Page
    |--------------------------------------------------------------------------
    */

    public function test_paid_customer_can_view_confirmation_page(): void
    {
        $this->loginCustomer();

        $order = $this->createOrder();

        $payment = $this->initializePayment($order);

        $this->verifyPayment($order, $payment);

        $this->get(
            route('checkout.confirmation', $order->public_id)
        )
            ->assertOk()
            ->assertViewIs('checkout.confirmation')
            ->assertSee($order->order_number);
    }

    /*
    |--------------------------------------------------------------------------
    | Test 15: Expired Checkout Recovery
    |--------------------------------------------------------------------------
    */

    public function test_customer_can_restart_checkout_after_unpaid_expiry(): void
    {
        $this->loginCustomer();

        $order = $this->createOrder();

        $this->travel(31)->minutes();

        try {

            $this->artisan(
                'orders:expire-unpaid'
            )->assertExitCode(0);

            $this->assertSame(
                OrderStatus::Expired,
                $order->fresh()->status
            );

            $this->assertSame(
                0,
                (int) $this->variant->fresh()->reserved_stock
            );

            $this->get(
                route('checkout.index')
            )->assertOk();

            $newOrder = $this->createOrder();

            $this->assertNotSame(
                $order->id,
                $newOrder->id
            );

            $this->assertDatabaseCount('orders', 2);

        } finally {

            $this->travelBack();
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Test 16: Complete Checkout Journey
    |--------------------------------------------------------------------------
    */

    public function test_complete_customer_checkout_journey(): void
    {
        $this->loginCustomer();

        // Open checkout.

        $this->get(
            route('checkout.index')
        )->assertOk();

        // Create order.

        $order = $this->createOrder();

        // View payment page.

        $this->get(
            route('checkout.payment', $order->public_id)
        )->assertOk();

        // Initialize payment.

        $payment = $this->initializePayment($order);

        // Return from Paystack.

        $this->get(
            route('payment.callback', [
                'reference' => $payment->reference,
                'trxref' => $payment->reference,
            ])
        )->assertRedirect(
            route(
                'checkout.processing',
                $order->public_id
            )
        );

        // View processing page.

        $this->get(
            route('checkout.processing', $order->public_id)
        )->assertOk();

        // Independently verify payment.

        $this->verifyPayment($order, $payment);

        // Retrieve confirmed status.

        $this->getJson(
            route(
                'checkout.payment.status',
                $order->public_id
            )
        )
            ->assertOk()
            ->assertJson([
                'confirmed' => true,
                'payment_applied' => true,
            ]);

        // View order confirmation.

        $this->get(
            route(
                'checkout.confirmation',
                $order->public_id
            )
        )
            ->assertOk()
            ->assertSee($order->order_number);

        // Process post-payment operations.

        $this->artisan(
            'orders:process-confirmed',
            [
                '--limit' => 20,
            ]
        )->assertExitCode(0);

        $order->refresh();

        $payment->refresh();

        // Validate final order state.

        $this->assertSame(
            OrderStatus::Confirmed,
            $order->status
        );

        $this->assertSame(
            PaymentStatus::Paid,
            $order->payment_status
        );

        $this->assertSame(
            (int) $order->total_minor,
            (int) $order->paid_minor
        );

        $this->assertTrue(
            $payment->isApplied()
        );

        $this->assertNotNull(
            $order->cart_cleaned_at
        );

        $this->assertNotNull(
            $order->confirmation_email_sent_at
        );

        // Validate inventory.

        $this->assertSame(
            $this->originalStock - 2,
            (int) $this->variant->fresh()->stock
        );

        $this->assertSame(
            0,
            (int) $this->variant->fresh()->reserved_stock
        );

        // Validate shopping bag.

        $this->assertDatabaseMissing('cart_items', [
            'id' => $this->cartItem->id,
        ]);

        // Validate confirmation email.

        Mail::assertSent(
            OrderConfirmationMail::class,
            function (OrderConfirmationMail $mail)
                use ($order) {

                return $mail->hasTo(
                    $this->customer->email
                ) && $mail->order->id === $order->id;
            }
        );

        Mail::assertSentCount(1);

        // Ensure no duplicate records.

        $this->assertDatabaseCount('orders', 1);

        $this->assertDatabaseCount('payments', 1);
    }

    /*
    |--------------------------------------------------------------------------
    | Test 17: Missing Session Security Identity
    |--------------------------------------------------------------------------
    */

    public function test_missing_session_security_identity_is_rejected(): void
    {
        $this->actingAs(
            $this->customer,
            'web'
        );

        $this->withSession([
            'security_version' =>
                (int) $this->customer->security_version,

            'security_user_id' => null,
        ]);

        $this->postJson(
            route('checkout.preview'),
            [
                'address_id' => $this->address->id,
            ]
        )
            ->assertUnauthorized()
            ->assertJson([
                'success' => false,
                'message' =>
                    'Your session has expired. Please sign in again.',
            ]);

        $this->assertDatabaseCount('orders', 0);
    }

    /*
    |--------------------------------------------------------------------------
    | Test 18: Invalid Session Security Version
    |--------------------------------------------------------------------------
    */

    public function test_invalid_session_security_version_is_rejected(): void
    {
        $this->loginCustomer();

        $this->withSession([
            'security_version' => 999,
        ]);

        $this->postJson(
            route('checkout.preview'),
            [
                'address_id' => $this->address->id,
            ]
        )->assertUnauthorized();

        $this->assertDatabaseCount('orders', 0);
    }

    /*
    |--------------------------------------------------------------------------
    | Test 19: Inactive Customer
    |--------------------------------------------------------------------------
    */

    public function test_inactive_customer_cannot_checkout(): void
    {
        $this->customer->forceFill([
            'is_active' => false,
        ])->saveOrFail();

        $this->loginCustomer();

        $this->postJson(
            route('checkout.preview'),
            [
                'address_id' => $this->address->id,
            ]
        )
            ->assertForbidden()
            ->assertJson([
                'success' => false,
                'message' =>
                    'Your account is currently unavailable.',
            ]);

        $this->assertDatabaseCount('orders', 0);
    }

    /*
    |--------------------------------------------------------------------------
    | Test 20: Conflicting Callback References
    |--------------------------------------------------------------------------
    */

    public function test_conflicting_callback_references_are_rejected(): void
    {
        $this->loginCustomer();

        $order = $this->createOrder();

        $payment = $this->initializePayment($order);

        $this->getJson(
            route('payment.callback', [
                'reference' => $payment->reference,
                'trxref' => 'different-reference',
            ])
        )->assertStatus(400);

        $this->assertFalse(
            $payment->fresh()->isApplied()
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 21: Callback Ownership Protection
    |--------------------------------------------------------------------------
    */

    public function test_customer_cannot_use_another_customers_payment_callback(): void
    {
        $this->loginCustomer();

        $order = $this->createOrder();

        $payment = $this->initializePayment($order);

        $this->loginCustomer(
            $this->anotherCustomer()
        );

        $this->getJson(
            route('payment.callback', [
                'reference' => $payment->reference,
            ])
        )->assertNotFound();

        $this->assertFalse(
            $payment->fresh()->isApplied()
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 22: Duplicate Checkout Submission
    |--------------------------------------------------------------------------
    */

    public function test_duplicate_checkout_submission_returns_original_order(): void
    {
        $this->loginCustomer();

        $preview = $this->createPreview();

        $this->post(
            route('checkout.store'),
            $preview
        )->assertSessionHasNoErrors();

        $order = Order::query()
            ->where('user_id', $this->customer->id)
            ->firstOrFail();

        $this->post(
            route('checkout.store'),
            $preview
        )->assertRedirect(
            route(
                'checkout.payment',
                $order->public_id
            )
        );

        $this->assertDatabaseCount('orders', 1);

        $this->assertSame(
            2,
            (int) $this->variant->fresh()->reserved_stock
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 23: Modified Checkout Fingerprint
    |--------------------------------------------------------------------------
    */

    public function test_modified_checkout_fingerprint_is_rejected(): void
    {
        $this->loginCustomer();

        $preview = $this->createPreview();

        $preview['checkout_fingerprint'] =
            str_repeat(
                $preview['checkout_fingerprint'] === str_repeat('0', 64)
                    ? '1'
                    : '0',
                64
            );

        $this->postJson(
            route('checkout.store'),
            $preview
        )
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'checkout',
            ]);

        $this->assertDatabaseCount('orders', 0);

        $this->assertSame(
            0,
            (int) $this->variant->fresh()->reserved_stock
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 24: Repeated Payment Verification
    |--------------------------------------------------------------------------
    */

    public function test_repeated_http_verification_does_not_apply_payment_twice(): void
    {
        $this->loginCustomer();

        $order = $this->createOrder();

        $payment = $this->initializePayment($order);

        $this->verifyPayment($order, $payment);

        $this->postJson(
            route(
                'checkout.payment.verify',
                $order->public_id
            )
        )
            ->assertOk()
            ->assertJson([
                'confirmed' => true,
                'payment_applied' => true,
            ]);

        $this->assertSame(
            $this->originalStock - 2,
            (int) $this->variant->fresh()->stock
        );

        $this->assertSame(
            0,
            (int) $this->variant->fresh()->reserved_stock
        );

        $this->assertDatabaseCount('payments', 1);
    }
}