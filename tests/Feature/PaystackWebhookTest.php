<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Address;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Order;
use App\Models\Payment;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\OrderService;
use App\Services\PaymentService;
use App\Services\PaymentReferenceService;
use App\Services\PaystackService;
use Database\Seeders\ProductSeeder;
use Database\Seeders\ShippingSeeder;
use Database\Seeders\StoreSettingsSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Mockery;
use Tests\TestCase;

class PaystackWebhookTest extends TestCase
{
    use DatabaseMigrations;

    private const SIGNING_SECRET =
        'whsec_vtb_automated_testing_secret';

    private User $customer;

    private Order $order;

    private Payment $payment;

    private ProductVariant $variant;

    private int $originalStock;

    private $gateway;

    protected function setUp(): void
    {
        parent::setUp();

        /*
        |--------------------------------------------------------------------------
        | Testing Configuration
        |--------------------------------------------------------------------------
        */

        config([
            'checkout.reservation_minutes' => 30,
            'checkout.currency' => 'NGN',

            'paystack_webhooks.signing_secret' =>
                self::SIGNING_SECRET,

            'paystack_webhooks.timestamp_tolerance' =>
                300,

            'paystack_webhooks.maximum_payload_size' =>
                262144,

            'paystack_webhooks.allow_legacy_signature' =>
                false,
        ]);

        Http::preventStrayRequests();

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
            'name' => 'VTB Webhook Customer',
            'email' => 'webhook@example.test',
            'email_verified_at' => now(),
            'role' => 'customer',
            'is_active' => true,
            'security_version' => 1,
        ]);

        /*
        |--------------------------------------------------------------------------
        | Create Address
        |--------------------------------------------------------------------------
        */

        $address = new Address();

        $address->forceFill([
            'user_id' => $this->customer->id,
            'label' => 'Home',
            'recipient_name' => 'VTB Webhook Customer',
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
        | Mock External Gateway
        |--------------------------------------------------------------------------
        |
        | The webhook controller and modern signature
        | verification service remain real.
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
                    'access_code' => 'vtb-webhook-test',
                    'provider_status' => 'initialized',
                    'environment' => 'test',
                    'merchant_account' => 'vtb-testing',
                ];
            });

        $this->app->instance(
            PaystackService::class,
            $this->gateway
        );

        /*
        |--------------------------------------------------------------------------
        | Create Real Order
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

        /*
        |--------------------------------------------------------------------------
        | Initialize Payment
        |--------------------------------------------------------------------------
        */

        $this->payment = app(PaymentService::class)
            ->initializePayment(
                $this->customer,
                $this->order,
                'card',
                'http://localhost/payment/callback'
            );

        /*
         * Set verification in the future so we can
         * detect whether the webhook reschedules it.
         */

        $this->payment->forceFill([
            'next_verification_at' =>
                now()->addMinutes(10),
        ])->saveOrFail();
    }

    /*
    |--------------------------------------------------------------------------
    | Build Webhook Payload
    |--------------------------------------------------------------------------
    */

    private function payload(
        array $overrides = [],
        string $event = 'charge.success'
    ): string {

        return json_encode([
            'event' => $event,

            'data' => array_replace([
                'id' => 987654321,
                'reference' => $this->payment->reference,
                'domain' => 'test',
                'status' => 'success',
                'amount' => $this->payment->amount_minor,
                'currency' => 'NGN',
                'channel' => 'card',
                'paid_at' =>
                    now()->utc()->toIso8601String(),
            ], $overrides),

        ], JSON_THROW_ON_ERROR);
    }

    /*
    |--------------------------------------------------------------------------
    | Generate Modern Webhook Signature
    |--------------------------------------------------------------------------
    */

    private function signature(
        string $payload,
        ?int $timestamp = null
    ): string {

        $timestamp ??= now()->getTimestamp();

        $digest = hash_hmac(
            'sha512',
            $timestamp . '.' . $payload,
            self::SIGNING_SECRET
        );

        return 't=' . $timestamp
            . ',v1=whk_vtb_testing:' . $digest;
    }

    /*
    |--------------------------------------------------------------------------
    | Send Raw Webhook Request
    |--------------------------------------------------------------------------
    */

    private function sendWebhook(
        string $payload,
        ?string $signature = null,
        array $extraHeaders = []
    ): TestResponse {

        $headers = array_merge([
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
        ], $extraHeaders);

        if ($signature !== null) {
            $headers['HTTP_PAYSTACK_SIGNATURE'] =
                $signature;
        }

        return $this->call(
            'POST',
            route('webhooks.paystack'),
            [],
            [],
            [],
            $headers,
            $payload
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Send Correctly Signed Webhook
    |--------------------------------------------------------------------------
    */

    private function sendSignedWebhook(
        string $payload
    ): TestResponse {

        return $this->sendWebhook(
            $payload,
            $this->signature($payload)
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Assert Order Remains Unconfirmed
    |--------------------------------------------------------------------------
    */

    private function assertOrderUnconfirmed(): void
    {
        $order = $this->order->fresh();

        $variant = $this->variant->fresh();

        $this->assertSame(
            OrderStatus::AwaitingPayment,
            $order->status
        );

        $this->assertSame(
            PaymentStatus::Pending,
            $order->payment_status
        );

        $this->assertSame(
            0,
            (int) $order->paid_minor
        );

        $this->assertFalse(
            $this->payment->fresh()->isApplied()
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
    | Assert Verification Has Not Been Scheduled Early
    |--------------------------------------------------------------------------
    */

    private function assertVerificationUnchanged(): void
    {
        $this->assertTrue(
            $this->payment
                ->fresh()
                ->next_verification_at
                ->isFuture()
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 1: Missing Signature
    |--------------------------------------------------------------------------
    */

    public function test_missing_signature_is_rejected(): void
    {
        $this->sendWebhook(
            $this->payload()
        )->assertStatus(401);

        $this->assertVerificationUnchanged();

        $this->assertOrderUnconfirmed();
    }

    /*
    |--------------------------------------------------------------------------
    | Test 2: Invalid Signature
    |--------------------------------------------------------------------------
    */

    public function test_invalid_signature_is_rejected(): void
    {
        $payload = $this->payload();

        $signature = 't=' . now()->getTimestamp()
            . ',v1=whk_vtb_testing:'
            . str_repeat('0', 128);

        $this->sendWebhook(
            $payload,
            $signature
        )->assertStatus(401);

        $this->assertVerificationUnchanged();

        $this->assertOrderUnconfirmed();
    }

    /*
    |--------------------------------------------------------------------------
    | Test 3: Tampered Payload
    |--------------------------------------------------------------------------
    */

    public function test_tampered_payload_is_rejected(): void
    {
        $original = $this->payload();

        $signature = $this->signature($original);

        $tampered = $this->payload([
            'amount' => 100,
        ]);

        $this->sendWebhook(
            $tampered,
            $signature
        )->assertStatus(401);

        $this->assertVerificationUnchanged();

        $this->assertOrderUnconfirmed();
    }

    /*
    |--------------------------------------------------------------------------
    | Test 4: Expired Signature Timestamp
    |--------------------------------------------------------------------------
    */

    public function test_expired_signature_is_rejected(): void
    {
        $payload = $this->payload();

        $timestamp = now()
            ->subMinutes(10)
            ->getTimestamp();

        $this->sendWebhook(
            $payload,
            $this->signature($payload, $timestamp)
        )->assertStatus(401);

        $this->assertVerificationUnchanged();
    }

    /*
    |--------------------------------------------------------------------------
    | Test 5: Future Signature Timestamp
    |--------------------------------------------------------------------------
    */

    public function test_future_signature_is_rejected(): void
    {
        $payload = $this->payload();

        $timestamp = now()
            ->addMinutes(10)
            ->getTimestamp();

        $this->sendWebhook(
            $payload,
            $this->signature($payload, $timestamp)
        )->assertStatus(401);

        $this->assertVerificationUnchanged();
    }

    /*
    |--------------------------------------------------------------------------
    | Test 6: Duplicate Timestamp Fields
    |--------------------------------------------------------------------------
    */

    public function test_duplicate_signature_timestamps_are_rejected(): void
    {
        $payload = $this->payload();

        $signature = $this->signature($payload)
            . ',t=' . now()->getTimestamp();

        $this->sendWebhook(
            $payload,
            $signature
        )->assertStatus(401);

        $this->assertVerificationUnchanged();
    }

    /*
    |--------------------------------------------------------------------------
    | Test 7: Valid Signature
    |--------------------------------------------------------------------------
    */

    public function test_valid_signature_is_accepted(): void
    {
        $this->sendSignedWebhook(
            $this->payload()
        )
            ->assertOk()
            ->assertJson([
                'success' => true,
            ]);

        $this->assertOrderUnconfirmed();
    }

    /*
    |--------------------------------------------------------------------------
    | Test 8: Invalid JSON
    |--------------------------------------------------------------------------
    */

    public function test_signed_invalid_json_is_rejected(): void
    {
        $this->sendSignedWebhook(
            '{"event":'
        )->assertStatus(400);

        $this->assertVerificationUnchanged();
    }

    /*
    |--------------------------------------------------------------------------
    | Test 9: Invalid Reference
    |--------------------------------------------------------------------------
    */

    public function test_invalid_payment_reference_is_rejected(): void
    {
        $this->sendSignedWebhook(
            $this->payload([
                'reference' => 'invalid reference!',
            ])
        )->assertStatus(400);

        $this->assertVerificationUnchanged();
    }

    /*
    |--------------------------------------------------------------------------
    | Test 10: Missing Payment Data
    |--------------------------------------------------------------------------
    */

    public function test_missing_payment_data_is_rejected(): void
    {
        $payload = json_encode([
            'event' => 'charge.success',
        ], JSON_THROW_ON_ERROR);

        $this->sendSignedWebhook(
            $payload
        )->assertStatus(400);

        $this->assertVerificationUnchanged();
    }

    /*
    |--------------------------------------------------------------------------
    | Test 11: Unknown Payment
    |--------------------------------------------------------------------------
    */

    public function test_unknown_payment_is_ignored(): void
    {
        $reference = app(
            PaymentReferenceService::class
        )->generatePaymentReference(1);

        $this->sendSignedWebhook(
            $this->payload([
                'reference' => $reference,
            ])
        )->assertOk();

        $this->assertVerificationUnchanged();

        $this->assertDatabaseCount(
            'payments',
            1
        );

        $this->assertOrderUnconfirmed();
    }

    /*
    |--------------------------------------------------------------------------
    | Test 12: Unsupported Event
    |--------------------------------------------------------------------------
    */

    public function test_unsupported_event_is_ignored(): void
    {
        $this->sendSignedWebhook(
            $this->payload(
                [],
                'refund.processed'
            )
        )->assertOk();

        $this->assertVerificationUnchanged();

        $this->assertOrderUnconfirmed();
    }

    /*
    |--------------------------------------------------------------------------
    | Test 13: Wrong Environment
    |--------------------------------------------------------------------------
    */

    public function test_wrong_environment_is_ignored(): void
    {
        $this->sendSignedWebhook(
            $this->payload([
                'domain' => 'live',
            ])
        )->assertOk();

        $this->assertVerificationUnchanged();

        $this->assertOrderUnconfirmed();
    }

    /*
    |--------------------------------------------------------------------------
    | Test 14: Schedule Independent Verification
    |--------------------------------------------------------------------------
    */

    public function test_valid_webhook_schedules_payment_verification(): void
    {
        $this->assertVerificationUnchanged();

        $this->sendSignedWebhook(
            $this->payload()
        )->assertOk();

        $payment = $this->payment->fresh();

        $this->assertNotNull(
            $payment->next_verification_at
        );

        $this->assertTrue(
            $payment->next_verification_at->lte(now())
        );

        $this->assertOrderUnconfirmed();
    }

    /*
    |--------------------------------------------------------------------------
    | Test 15: Duplicate Webhook
    |--------------------------------------------------------------------------
    */

    public function test_duplicate_webhook_does_not_apply_payment(): void
    {
        $payload = $this->payload();

        $signature = $this->signature($payload);

        $this->sendWebhook(
            $payload,
            $signature
        )->assertOk();

        $scheduledAt = $this->payment
            ->fresh()
            ->next_verification_at
            ->getTimestamp();

        $this->sendWebhook(
            $payload,
            $signature
        )->assertOk();

        $this->assertSame(
            $scheduledAt,
            $this->payment
                ->fresh()
                ->next_verification_at
                ->getTimestamp()
        );

        $this->assertDatabaseCount(
            'payments',
            1
        );

        $this->assertOrderUnconfirmed();
    }

    /*
    |--------------------------------------------------------------------------
    | Test 16: Already Applied Payment
    |--------------------------------------------------------------------------
    */

    public function test_webhook_for_applied_payment_is_ignored(): void
    {
        $this->gateway
            ->shouldReceive('verifyTransaction')
            ->once()
            ->with($this->payment->reference)
            ->andReturn([
                'provider_transaction_id' => '987654321',
                'reference' => $this->payment->reference,
                'provider_status' => 'success',
                'environment' => 'test',
                'merchant_account' => 'vtb-testing',
                'amount_minor' =>
                    $this->payment->amount_minor,
                'requested_amount_minor' =>
                    $this->payment->amount_minor,
                'currency' => 'NGN',
                'channel' => 'card',
                'fee_minor' => 10000,
                'paid_at' =>
                    now()->utc()->toIso8601String(),
                'is_successful' => true,
            ]);

        $verified = app(PaymentService::class)
            ->verifyPayment($this->payment);

        $this->assertTrue(
            $verified->isApplied()
        );

        $this->assertSame(
            PaymentStatus::Paid,
            $this->order->fresh()->payment_status
        );

        $nextVerificationAt =
            $verified->next_verification_at?->getTimestamp();

        $payload = $this->payload();

        $this->sendSignedWebhook(
            $payload
        )->assertOk();

        $this->sendSignedWebhook(
            $payload
        )->assertOk();

        $this->assertSame(
            $nextVerificationAt,
            $this->payment
                ->fresh()
                ->next_verification_at
                ?->getTimestamp()
        );

        $this->assertSame(
            $this->originalStock - 2,
            (int) $this->variant->fresh()->stock
        );

        $this->assertSame(
            0,
            (int) $this->variant->fresh()->reserved_stock
        );

        $this->assertDatabaseCount(
            'payments',
            1
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 17: Never Trust Webhook Amount
    |--------------------------------------------------------------------------
    */

    public function test_webhook_amount_does_not_confirm_order(): void
    {
        $this->sendSignedWebhook(
            $this->payload([
                'amount' =>
                    $this->payment->amount_minor * 10,
            ])
        )->assertOk();

        $this->assertOrderUnconfirmed();

        $this->assertSame(
            0,
            (int) $this->payment->fresh()->paid_minor
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Test 18: Oversized Payload
    |--------------------------------------------------------------------------
    */

    public function test_oversized_payload_is_rejected(): void
    {
        $payload = str_repeat('a', 262145);

        $this->sendSignedWebhook(
            $payload
        )->assertStatus(401);

        $this->assertVerificationUnchanged();
    }

    /*
    |--------------------------------------------------------------------------
    | Test 19: Legacy Signature Disabled
    |--------------------------------------------------------------------------
    */

    public function test_legacy_signature_is_rejected_when_disabled(): void
    {
        $payload = $this->payload();

        $legacySignature = hash_hmac(
            'sha512',
            $payload,
            'sk_test_fake'
        );

        $this->sendWebhook(
            $payload,
            null,
            [
                'HTTP_X_PAYSTACK_SIGNATURE' =>
                    $legacySignature,
            ]
        )->assertStatus(401);

        $this->assertVerificationUnchanged();
    }

    /*
    |--------------------------------------------------------------------------
    | Test 20: Empty Payload
    |--------------------------------------------------------------------------
    */

    public function test_empty_payload_is_rejected(): void
    {
        $this->sendSignedWebhook(
            ''
        )->assertStatus(401);

        $this->assertVerificationUnchanged();
    }
}