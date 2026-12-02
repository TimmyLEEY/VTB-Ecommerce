<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\FulfillmentStatus;
use App\Enums\ShippingMode;

use App\Models\Address;
use App\Models\Cart;
use App\Models\CartItem;
use App\Models\Category;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderAddress;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class OrderService
{
    public function __construct(
        private readonly CheckoutCalculationService $calculationService,
        private readonly OrderNumberService $numberService,
        private readonly InventoryService $inventoryService,
        private readonly OrderStatusService $statusService
    ) {
    }

    /*
    |--------------------------------------------------------------------------
    | Generate checkout preview
    |--------------------------------------------------------------------------
    */

    public function preview(
        User $user,
        int $addressId,
        ?int $shippingRateId = null,
        ?string $customerNote = null
    ): array {

        $customerNote = $this->normalizeNote(
            $customerNote
        );

        $calculation = $this->calculationService->calculate(
            $user,
            $addressId,
            $shippingRateId
        );

        return [
            ...$calculation,

            'customer_note' => $customerNote,

            'checkout_token' =>
                $this->numberService->generateCheckoutToken(),

            'checkout_fingerprint' =>
                $this->generateFingerprint(
                    $calculation,
                    $customerNote
                ),
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Secure order creation
    |--------------------------------------------------------------------------
    */

    public function createOrder(
        User $user,
        int $addressId,
        string $checkoutToken,
        string $checkoutFingerprint,
        ?int $shippingRateId = null,
        ?string $customerNote = null
    ): Order {

        $checkoutToken = strtolower(
            trim($checkoutToken)
        );

        $checkoutFingerprint = strtolower(
            trim($checkoutFingerprint)
        );

        if (!Str::isUuid($checkoutToken)) {

            $this->fail(
                'checkout_token',
                'Invalid checkout session. Please refresh checkout.'
            );
        }

        if (!preg_match(
            '/^[a-f0-9]{64}$/D',
            $checkoutFingerprint
        )) {

            $this->fail(
                'checkout',
                'Invalid checkout information.'
            );
        }

        $customerNote = $this->normalizeNote(
            $customerNote
        );

        return DB::transaction(function () use (
            $user,
            $addressId,
            $checkoutToken,
            $checkoutFingerprint,
            $shippingRateId,
            $customerNote
        ) {

            /*
            |--------------------------------------------------------------------------
            | Lock and validate customer
            |--------------------------------------------------------------------------
            */

            $customer = $this->lockCustomer($user);

            /*
            |--------------------------------------------------------------------------
            | Prevent duplicate order creation
            |--------------------------------------------------------------------------
            */

            $existingOrder = Order::query()
                ->where('checkout_token', $checkoutToken)
                ->lockForUpdate()
                ->first();

            if ($existingOrder) {

                if (
                    (int) $existingOrder->user_id !==
                    (int) $customer->id
                ) {

                    $this->fail(
                        'checkout',
                        'Invalid checkout session.'
                    );
                }

                if (
                    !$existingOrder->checkout_fingerprint ||
                    !hash_equals(
                        $existingOrder->checkout_fingerprint,
                        $checkoutFingerprint
                    )
                ) {

                    $this->fail(
                        'checkout',
                        'This checkout session has already been used.'
                    );
                }

                return $existingOrder->load([
                    'items',
                    'addresses',
                    'inventoryReservations',
                    'statusHistories',
                ]);
            }

            /*
            |--------------------------------------------------------------------------
            | Prevent multiple outstanding checkout orders
            |--------------------------------------------------------------------------
            */

            $pendingOrder = Order::query()
                ->where('user_id', $customer->id)
                ->where(
                    'status',
                    OrderStatus::AwaitingPayment->value
                )
                ->lockForUpdate()
                ->first();

            if ($pendingOrder) {

                $this->fail(
                    'checkout',
                    'You already have an order awaiting payment. Please review that order before creating another.'
                );
            }

            /*
            |--------------------------------------------------------------------------
            | Lock delivery address
            |--------------------------------------------------------------------------
            */

            $address = Address::query()
                ->where('user_id', $customer->id)
                ->whereKey($addressId)
                ->lockForUpdate()
                ->first();

            if (!$address) {

                $this->fail(
                    'address_id',
                    'Please select a valid delivery address.'
                );
            }

            /*
            |--------------------------------------------------------------------------
            | Lock customer shopping bag
            |--------------------------------------------------------------------------
            */

            $cart = Cart::query()
                ->where('user_id', $customer->id)
                ->lockForUpdate()
                ->first();

            if (!$cart) {

                $this->fail(
                    'cart',
                    'Your shopping bag is empty.'
                );
            }

            /*
            |--------------------------------------------------------------------------
            | Lock shopping bag items
            |--------------------------------------------------------------------------
            */

            $cartItems = CartItem::query()
                ->where('cart_id', $cart->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($cartItems->isEmpty()) {

                $this->fail(
                    'cart',
                    'Your shopping bag is empty.'
                );
            }

            /*
            |--------------------------------------------------------------------------
            | Validate shopping bag limits
            |--------------------------------------------------------------------------
            */

            $maximumDistinctItems = (int) config(
                'checkout.maximum_distinct_items',
                50
            );

            $maximumItems = (int) config(
                'checkout.maximum_items',
                100
            );

            if (
                $maximumDistinctItems < 1 ||
                $maximumItems < 1
            ) {
                throw new \LogicException(
                    'Invalid checkout quantity configuration.'
                );
            }

            if (
                $cartItems->count() > $maximumDistinctItems ||
                $cartItems->sum('quantity') > $maximumItems
            ) {

                $this->fail(
                    'cart',
                    'Your shopping bag exceeds the permitted checkout limits.'
                );
            }

            /*
            |--------------------------------------------------------------------------
            | Lock product variants in ascending ID order
            |--------------------------------------------------------------------------
            */

            $variantIds = $cartItems
                ->pluck('product_variant_id')
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->sort(SORT_NUMERIC)
                ->values();

            $variants = collect();

            foreach ($variantIds as $variantId) {

                $variant = ProductVariant::query()
                    ->whereKey($variantId)
                    ->lockForUpdate()
                    ->first();

                if (!$variant || !$variant->is_active) {

                    $this->fail(
                        'cart',
                        'Some products are no longer available.'
                    );
                }

                $variants->push($variant);
            }

            if (
                $variants->count() !==
                $variantIds->count()
            ) {

                $this->fail(
                    'cart',
                    'Some products are no longer available.'
                );
            }

            /*
            |--------------------------------------------------------------------------
            | Lock product prices and availability
            |--------------------------------------------------------------------------
            */

            $productIds = $variants
                ->pluck('product_id')
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->sort(SORT_NUMERIC)
                ->values();

            $products = collect();

            foreach ($productIds as $productId) {

                $product = Product::query()
                    ->whereKey($productId)
                    ->lockForUpdate()
                    ->first();

                if (!$product || !$product->is_active) {

                    $this->fail(
                        'cart',
                        'Some products are no longer available.'
                    );
                }

                $products->push($product);
            }

            if (
                $products->count() !==
                $productIds->count()
            ) {

                $this->fail(
                    'cart',
                    'Some products are no longer available.'
                );
            }

            /*
            |--------------------------------------------------------------------------
            | Lock product categories
            |--------------------------------------------------------------------------
            */

            $categoryIds = $products
                ->pluck('category_id')
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->sort(SORT_NUMERIC)
                ->values();

            $categories = collect();

            foreach ($categoryIds as $categoryId) {

                $category = Category::query()
                    ->whereKey($categoryId)
                    ->lockForUpdate()
                    ->first();

                if (!$category || !$category->is_active) {

                    $this->fail(
                        'cart',
                        'Some product categories are unavailable.'
                    );
                }

                $categories->push($category);
            }

            if (
                $categories->count() !==
                $categoryIds->count()
            ) {

                $this->fail(
                    'cart',
                    'Some product categories are unavailable.'
                );
            }

            /*
            |--------------------------------------------------------------------------
            | Validate current locked inventory
            |--------------------------------------------------------------------------
            */

            $variantsById = $variants->keyBy('id');

            $maximumVariantQuantity = (int) config(
                'checkout.maximum_quantity_per_variant',
                100
            );

            if ($maximumVariantQuantity < 1) {

                throw new \LogicException(
                    'Invalid maximum variant quantity.'
                );
            }

            foreach ($cartItems as $cartItem) {

                $variant = $variantsById->get(
                    $cartItem->product_variant_id
                );

                if (!$variant) {

                    $this->fail(
                        'cart',
                        'A product variant is no longer available.'
                    );
                }

                $quantity = (int) $cartItem->quantity;

                if (
                    $quantity < 1 ||
                    $quantity > $maximumVariantQuantity
                ) {

                    $this->fail(
                        'cart',
                        'Your shopping bag contains an invalid product quantity.'
                    );
                }

                if (
                    $variant->stock < 0 ||
                    $variant->reserved_stock < 0 ||
                    $variant->reserved_stock > $variant->stock
                ) {

                    throw new \LogicException(
                        "Invalid inventory balance for variant {$variant->id}."
                    );
                }

                if ($quantity > $variant->available_stock) {

                    $this->fail(
                        'cart',
                        "Insufficient stock for product {$variant->sku}."
                    );
                }
            }

            /*
            |--------------------------------------------------------------------------
            | Recalculate checkout inside transaction
            |--------------------------------------------------------------------------
            |
            | The CheckoutCalculationService will subsequently be updated
            | to calculate directly from the locked records.
            |
            */

          $calculation = $this->calculationService
    ->calculateFromLockedRecords(

        $customer,

        $address,

        $cart,

        $cartItems,

        $variants,

        $products,

        $categories,

        $shippingRateId

    );

            if (
                (int) $calculation['cart_id'] !==
                (int) $cart->id
            ) {

                $this->fail(
                    'cart',
                    'Your shopping bag has changed.'
                );
            }

            /*
            |--------------------------------------------------------------------------
            | Verify customer-approved checkout
            |--------------------------------------------------------------------------
            */

            $currentFingerprint = $this->generateFingerprint(
                $calculation,
                $customerNote
            );

            if (!hash_equals(
                $currentFingerprint,
                $checkoutFingerprint
            )) {

                $this->fail(
                    'checkout',
                    'Your order details have changed. Please review your shopping bag and confirm the updated total.'
                );
            }

            /*
            |--------------------------------------------------------------------------
            | Reservation expiration
            |--------------------------------------------------------------------------
            */

            $reservationMinutes = (int) config(
                'checkout.reservation_minutes',
                30
            );

            if (
                $reservationMinutes < 1 ||
                $reservationMinutes > 1440
            ) {

                throw new \LogicException(
                    'Invalid inventory reservation duration.'
                );
            }

            $expiresAt = now()->addMinutes(
                $reservationMinutes
            );

            /*
            |--------------------------------------------------------------------------
            | Create order record
            |--------------------------------------------------------------------------
            */

            $order = $this->storeOrder(
                $customer,
                $calculation,
                $checkoutToken,
                $checkoutFingerprint,
                $customerNote,
                $expiresAt
            );

            /*
            |--------------------------------------------------------------------------
            | Save order item snapshots
            |--------------------------------------------------------------------------
            */

            $this->storeOrderItems(
                $order,
                $calculation['items']
            );

            /*
            |--------------------------------------------------------------------------
            | Save delivery address snapshot
            |--------------------------------------------------------------------------
            */

            $this->storeOrderAddress(
                $order,
                $calculation['address']
            );

            /*
            |--------------------------------------------------------------------------
            | Reserve inventory
            |--------------------------------------------------------------------------
            */

            $this->inventoryService->reserveOrder(
                $order
            );

            /*
            |--------------------------------------------------------------------------
            | Record order creation history
            |--------------------------------------------------------------------------
            */

            $this->statusService->recordOrderCreated(
                $order
            );

            /*
            |--------------------------------------------------------------------------
            | Return completed order record
            |--------------------------------------------------------------------------
            */

            return $order->refresh()->load([
                'items',
                'addresses',
                'inventoryReservations',
                'statusHistories',
            ]);

        }, 3);
    }

    /*
    |--------------------------------------------------------------------------
    | Validate and lock customer account
    |--------------------------------------------------------------------------
    */

    private function lockCustomer(
        User $user
    ): User {

        $customer = User::query()
            ->whereKey($user->id)
            ->lockForUpdate()
            ->first();

        if (
            !$customer ||
            !$customer->is_active ||
            !$customer->isCustomer() ||
            !$customer->hasVerifiedEmail()
        ) {

            $this->fail(
                'customer',
                'Your account is not eligible to place orders.'
            );
        }

        if (
            (int) $customer->security_version !==
            (int) $user->security_version
        ) {

            $this->fail(
                'customer',
                'Your account security information has changed. Please sign in again.'
            );
        }

        return $customer;
    }

    /*
    |--------------------------------------------------------------------------
    | Store main order record
    |--------------------------------------------------------------------------
    */

    private function storeOrder(
        User $customer,
        array $calculation,
        string $checkoutToken,
        string $checkoutFingerprint,
        ?string $customerNote,
        \DateTimeInterface $expiresAt
    ): Order {

        $shipping = $calculation['shipping'];

        $order = new Order();

        $order->forceFill([

            'order_number' =>
                $this->numberService->generate(),

            'public_id' =>
                $this->numberService->generatePublicId(),

            'checkout_token' =>
                $checkoutToken,

            'checkout_fingerprint' =>
                $checkoutFingerprint,

            'user_id' =>
                $customer->id,

            'customer_name' =>
                $calculation['customer']['name'],

            'customer_email' =>
                $calculation['customer']['email'],

            'customer_phone' =>
                $calculation['customer']['phone'],

            'currency' =>
                $calculation['currency'],

            'subtotal_minor' =>
                $calculation['subtotal_minor'],

            'discount_minor' =>
                $calculation['discount_minor'],

            'shipping_fee_minor' =>
                $calculation['shipping_fee_minor'],

            'tax_minor' =>
                $calculation['tax_minor'],

            'total_minor' =>
                $calculation['total_minor'],

            'paid_minor' => 0,

            'refunded_minor' => 0,

            'item_count' =>
                $calculation['item_count'],

            'shipping_mode' =>
                ShippingMode::from(
                    $shipping['mode']
                ),

            'shipping_zone_id' =>
                $shipping['shipping_zone_id'],

            'shipping_rate_id' =>
                $shipping['shipping_rate_id'],

            'shipping_zone_name' =>
                $shipping['shipping_zone_name'],

            'shipping_method' =>
                $shipping['shipping_method'],

            'shipping_message' =>
                $shipping['message'],

            'delivery_days_min' =>
                $shipping['delivery_days_min'],

            'delivery_days_max' =>
                $shipping['delivery_days_max'],

            'status' =>
                OrderStatus::AwaitingPayment,

            'payment_status' =>
                PaymentStatus::Unpaid,

            'fulfillment_status' =>
                FulfillmentStatus::Unfulfilled,

            'customer_note' =>
                $customerNote,

            'expires_at' =>
                $expiresAt,

        ]);

        $order->saveOrFail();

        return $order;
    }

    /*
    |--------------------------------------------------------------------------
    | Store historical order items
    |--------------------------------------------------------------------------
    */

    private function storeOrderItems(
        Order $order,
        array $items
    ): void {

        foreach ($items as $item) {

            $orderItem = new OrderItem();

            $orderItem->forceFill([

                'order_id' =>
                    $order->id,

                'product_id' =>
                    $item['product_id'],

                'product_variant_id' =>
                    $item['product_variant_id'],

                'product_name' =>
                    $item['product_name'],

                'product_slug' =>
                    $item['product_slug'],

                'product_sku' =>
                    $item['product_sku'],

                'variant_sku' =>
                    $item['variant_sku'],

                'category_name' =>
                    $item['category_name'],

                'collection_name' =>
                    $item['collection_name'],

                'color' =>
                    $item['color'],

                'color_hex' =>
                    $item['color_hex'],

                'size' =>
                    $item['size'],

                'image_path' =>
                    $item['image_path'],

                'quantity' =>
                    $item['quantity'],

                'unit_price_minor' =>
                    $item['unit_price_minor'],

                'original_unit_price_minor' =>
                    $item['original_unit_price_minor'],

                'subtotal_minor' =>
                    $item['subtotal_minor'],

                'discount_minor' =>
                    $item['discount_minor'],

                'total_minor' =>
                    $item['total_minor'],

                'refunded_quantity' => 0,

                'refunded_minor' => 0,

            ]);

            $orderItem->saveOrFail();
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Store historical delivery address
    |--------------------------------------------------------------------------
    */

    private function storeOrderAddress(
        Order $order,
        array $address
    ): void {

        $orderAddress = new OrderAddress();

        $orderAddress->forceFill([

            'order_id' =>
                $order->id,

            'type' => 'shipping',

            'recipient_name' =>
                $address['recipient_name'],

            'phone' =>
                $address['phone'],

            'country_code' =>
                $address['country_code'],

            'country_name' =>
                $this->getCountryName(
                    $address['country_code']
                ),

            'state' =>
                $address['state'],

            'city' =>
                $address['city'],

            'address_line_1' =>
                $address['address_line_1'],

            'address_line_2' =>
                $address['address_line_2'],

            'postal_code' =>
                $address['postal_code'],

            'landmark' =>
                $address['landmark'],

        ]);

        $orderAddress->saveOrFail();
    }

    /*
    |--------------------------------------------------------------------------
    | Generate checkout fingerprint
    |--------------------------------------------------------------------------
    */

    private function generateFingerprint(
        array $calculation,
        ?string $customerNote
    ): string {

        $items = collect($calculation['items'])
            ->sortBy('product_variant_id')
            ->map(fn ($item) => [

                'product_id' =>
                    (int) $item['product_id'],

                'variant_id' =>
                    (int) $item['product_variant_id'],

                'product_name' =>
                    $item['product_name'],

                'product_sku' =>
                    $item['product_sku'],

                'variant_sku' =>
                    $item['variant_sku'],

                'color' =>
                    $item['color'],

                'size' =>
                    $item['size'],

                'quantity' =>
                    (int) $item['quantity'],

                'unit_price_minor' =>
                    (int) $item['unit_price_minor'],

                'discount_minor' =>
                    (int) $item['discount_minor'],

                'total_minor' =>
                    (int) $item['total_minor'],

            ])
            ->values()
            ->all();

        $address = $calculation['address'];

        $shipping = $calculation['shipping'];

        $payload = [

            'customer_id' =>
                (int) $calculation['customer']['id'],

            'cart_id' =>
                (int) $calculation['cart_id'],

            'currency' =>
                $calculation['currency'],

            'items' => $items,

            'address' => [

                'id' =>
                    (int) $address['id'],

                'recipient_name' =>
                    $address['recipient_name'],

                'phone' =>
                    $address['phone'],

                'country_code' =>
                    $address['country_code'],

                'state' =>
                    $address['state'],

                'city' =>
                    $address['city'],

                'address_line_1' =>
                    $address['address_line_1'],

                'address_line_2' =>
                    $address['address_line_2'],

                'postal_code' =>
                    $address['postal_code'],

                'landmark' =>
                    $address['landmark'],

            ],

            'shipping' => [

                'mode' =>
                    $shipping['mode'],

                'zone_id' =>
                    $shipping['shipping_zone_id'],

                'rate_id' =>
                    $shipping['shipping_rate_id'],

                'method' =>
                    $shipping['shipping_method'],

                'fee_minor' =>
                    (int) $shipping['shipping_fee_minor'],

                'delivery_days_min' =>
                    $shipping['delivery_days_min'],

                'delivery_days_max' =>
                    $shipping['delivery_days_max'],

                'message' =>
                    $shipping['message'],

            ],

            'subtotal_minor' =>
                (int) $calculation['subtotal_minor'],

            'discount_minor' =>
                (int) $calculation['discount_minor'],

            'shipping_fee_minor' =>
                (int) $calculation['shipping_fee_minor'],

            'tax_minor' =>
                (int) $calculation['tax_minor'],

            'total_minor' =>
                (int) $calculation['total_minor'],

            'customer_note' =>
                $customerNote,

        ];

        return hash(
            'sha256',
            json_encode(
                $payload,
                JSON_UNESCAPED_UNICODE |
                JSON_UNESCAPED_SLASHES |
                JSON_THROW_ON_ERROR
            )
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Normalize customer order note
    |--------------------------------------------------------------------------
    */

    private function normalizeNote(
        ?string $note
    ): ?string {

        if ($note === null) {
            return null;
        }

        $note = trim($note);

        if ($note === '') {
            return null;
        }

        $maximumLength = (int) config(
            'checkout.maximum_customer_note_length',
            500
        );

        if (mb_strlen($note) > $maximumLength) {

            $this->fail(
                'customer_note',
                "Your order note cannot exceed {$maximumLength} characters."
            );
        }

        return $note;
    }

    /*
    |--------------------------------------------------------------------------
    | Country name snapshot
    |--------------------------------------------------------------------------
    */

    private function getCountryName(
        string $countryCode
    ): string {

        $countries = [

            'NG' => 'Nigeria',

            'GH' => 'Ghana',

            'GB' => 'United Kingdom',

            'US' => 'United States',

            'CA' => 'Canada',

            'ZA' => 'South Africa',

            'KE' => 'Kenya',

            'DE' => 'Germany',

            'FR' => 'France',

            'AE' => 'United Arab Emirates',

            'AU' => 'Australia',

        ];

        $countryCode = strtoupper(
            trim($countryCode)
        );

        return $countries[$countryCode]
            ?? $countryCode;
    }

    /*
    |--------------------------------------------------------------------------
    | Order validation failure
    |--------------------------------------------------------------------------
    */

    private function fail(
        string $field,
        string $message
    ): never {

        throw ValidationException::withMessages([
            $field => $message,
        ]);
    }
}