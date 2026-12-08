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
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use LogicException;

class OrderService
{
    public function __construct(
        private readonly CheckoutCalculationService $calculationService,
        private readonly OrderNumberService $numberService,
        private readonly InventoryService $inventoryService,
        private readonly OrderStatusService $statusService,
        private readonly OrderExpiryService $expiryService
    ) {}

    /*
    |--------------------------------------------------------------------------
    | Resolve Expired Customer Orders
    |--------------------------------------------------------------------------
    */

    public function resolveExpiredOrders(User $user): int
    {
        if (
            !$user->isActive()
            || !$user->isCustomer()
            || !$user->hasVerifiedEmail()
        ) {
            $this->fail(
                'customer',
                'Your account is not eligible for checkout.'
            );
        }

        return $this->expiryService
            ->expireCustomerOrders($user->id);
    }

    /*
    |--------------------------------------------------------------------------
    | Find Outstanding Customer Order
    |--------------------------------------------------------------------------
    */

  public function getOutstandingOrder(
    User $user
): ?Order {

    $this->resolveExpiredOrders($user);

    return Order::query()
        ->where('user_id', $user->id)
        ->where(
            'status',
            OrderStatus::AwaitingPayment->value
        )
        ->where(function ($query) {
            $query->whereNull('expires_at')
                ->orWhere('expires_at', '>', now());
        })
        ->latest('id')
        ->first();
}

    /*
    |--------------------------------------------------------------------------
    | Generate Checkout Preview
    |--------------------------------------------------------------------------
    */

    public function preview(
        User $user,
        int $addressId,
        ?int $shippingRateId = null,
        ?string $customerNote = null
    ): array {

        $outstandingOrder =
            $this->getOutstandingOrder($user);

        if ($outstandingOrder) {

            $this->fail(
                'checkout',

                $outstandingOrder->isExpired()

                    ? 'Your previous payment requires reconciliation before starting another checkout.'

                    : 'You already have an active checkout. Please complete or review your existing order.'
            );
        }


        app(CheckoutCartGuardService::class)
    ->ensureReady($user);

        $customerNote =
            $this->normalizeNote($customerNote);

        $calculation =
            $this->calculationService->calculate(
                $user,
                $addressId,
                $shippingRateId
            );

        return [

            ...$calculation,

            'customer_note' => $customerNote,

            'checkout_token' =>
                $this->numberService
                    ->generateCheckoutToken(),

            'checkout_fingerprint' =>
                $this->generateFingerprint(
                    $calculation,
                    $customerNote
                ),

        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Secure Order Creation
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

        if (
            !preg_match(
                '/\A[a-f0-9]{64}\z/',
                $checkoutFingerprint
            )
        ) {

            $this->fail(
                'checkout',
                'Invalid checkout information.'
            );
        }

        $customerNote =
            $this->normalizeNote($customerNote);

        /*
         * Expiry is completed outside the new order
         * transaction so a failed checkout cannot
         * undo a safely released reservation.
         */

        $this->resolveExpiredOrders($user);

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
            | Lock Customer
            |--------------------------------------------------------------------------
            */

            $customer = $this->lockCustomer($user);

            /*
            |--------------------------------------------------------------------------
            | Prevent Duplicate Orders
            |--------------------------------------------------------------------------
            */

            $existingOrder = Order::query()
                ->where(
                    'checkout_token',
                    $checkoutToken
                )
                ->lockForUpdate()
                ->first();

            if ($existingOrder) {

                if (
                    (int) $existingOrder->user_id
                    !== (int) $customer->id
                ) {

                    $this->fail(
                        'checkout',
                        'Invalid checkout session.'
                    );
                }

                if (
                    !$existingOrder->checkout_fingerprint

                    || !hash_equals(
                        $existingOrder->checkout_fingerprint,
                        $checkoutFingerprint
                    )
                ) {

                    $this->fail(
                        'checkout',
                        'This checkout session has already been used.'
                    );
                }

                if (
                    in_array(
                        $existingOrder->status,
                        [
                            OrderStatus::Expired,
                            OrderStatus::Cancelled,
                        ],
                        true
                    )
                ) {

                    $this->fail(
                        'checkout',
                        'This checkout session has ended. Please refresh checkout to start a new order.'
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
            | Prevent Multiple Outstanding Orders
            |--------------------------------------------------------------------------
            */

          $pendingOrder = Order::query()
    ->where('user_id', $customer->id)
    ->where(
        'status',
        OrderStatus::AwaitingPayment->value
    )
    ->where(function ($query) {
        $query->whereNull('expires_at')
            ->orWhere('expires_at', '>', now());
    })
    ->orderBy('id')
    ->lockForUpdate()
    ->first();

if ($pendingOrder) {

    $this->fail(
        'checkout',
        'You already have an active order awaiting payment. Please complete or review that order first.'
    );
}

            /*
            |--------------------------------------------------------------------------
            | Lock Delivery Address
            |--------------------------------------------------------------------------
            */

            app(CheckoutCartGuardService::class)
    ->ensureReady($customer);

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
            | Lock Shopping Bag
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
            | Lock Shopping Bag Items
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
            | Validate Shopping Bag Limits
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
                $maximumDistinctItems < 1
                || $maximumItems < 1
            ) {

                throw new LogicException(
                    'Invalid checkout quantity configuration.'
                );
            }

            if (
                $cartItems->count() > $maximumDistinctItems

                || $cartItems->sum('quantity') > $maximumItems
            ) {

                $this->fail(
                    'cart',
                    'Your shopping bag exceeds the permitted checkout limits.'
                );
            }

            /*
            |--------------------------------------------------------------------------
            | Lock Product Variants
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

                if (
                    !$variant
                    || !$variant->is_active
                ) {

                    $this->fail(
                        'cart',
                        'Some products are no longer available.'
                    );
                }

                $variants->push($variant);
            }

            if (
                $variants->count()
                !== $variantIds->count()
            ) {

                $this->fail(
                    'cart',
                    'Some products are no longer available.'
                );
            }

            /*
            |--------------------------------------------------------------------------
            | Lock Products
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

                if (
                    !$product
                    || !$product->is_active
                ) {

                    $this->fail(
                        'cart',
                        'Some products are no longer available.'
                    );
                }

                $products->push($product);
            }

            if (
                $products->count()
                !== $productIds->count()
            ) {

                $this->fail(
                    'cart',
                    'Some products are no longer available.'
                );
            }

            /*
            |--------------------------------------------------------------------------
            | Lock Product Categories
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

                if (
                    !$category
                    || !$category->is_active
                ) {

                    $this->fail(
                        'cart',
                        'Some product categories are unavailable.'
                    );
                }

                $categories->push($category);
            }

            if (
                $categories->count()
                !== $categoryIds->count()
            ) {

                $this->fail(
                    'cart',
                    'Some product categories are unavailable.'
                );
            }

            /*
            |--------------------------------------------------------------------------
            | Validate Inventory
            |--------------------------------------------------------------------------
            */

            $variantsById = $variants->keyBy('id');

            $maximumVariantQuantity = (int) config(
                'checkout.maximum_quantity_per_variant',
                100
            );

            if ($maximumVariantQuantity < 1) {

                throw new LogicException(
                    'Invalid maximum variant quantity.'
                );
            }

            $quantitiesByVariant = [];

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
                    $quantity < 1
                    || $quantity > $maximumVariantQuantity
                ) {

                    $this->fail(
                        'cart',
                        'Your shopping bag contains an invalid product quantity.'
                    );
                }

                if (
                    $variant->stock < 0

                    || $variant->reserved_stock < 0

                    || $variant->reserved_stock > $variant->stock
                ) {

                    throw new LogicException(
                        "Invalid inventory balance for variant {$variant->id}."
                    );
                }

                $variantId = (int) $variant->id;

                $quantitiesByVariant[$variantId] =
                    ($quantitiesByVariant[$variantId] ?? 0)
                    + $quantity;

                if (
                    $quantitiesByVariant[$variantId]
                    > $maximumVariantQuantity
                ) {

                    $this->fail(
                        'cart',
                        'The maximum quantity for a product has been exceeded.'
                    );
                }

                if (
                    $quantitiesByVariant[$variantId]
                    > $variant->available_stock
                ) {

                    $this->fail(
                        'cart',
                        "Insufficient stock for product {$variant->sku}. Please review your shopping bag."
                    );
                }
            }

            /*
            |--------------------------------------------------------------------------
            | Recalculate Checkout
            |--------------------------------------------------------------------------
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
                (int) $calculation['cart_id']
                !== (int) $cart->id
            ) {

                $this->fail(
                    'cart',
                    'Your shopping bag has changed.'
                );
            }

            /*
            |--------------------------------------------------------------------------
            | Verify Checkout Fingerprint
            |--------------------------------------------------------------------------
            */

            $currentFingerprint =
                $this->generateFingerprint(
                    $calculation,
                    $customerNote
                );

            if (
                !hash_equals(
                    $currentFingerprint,
                    $checkoutFingerprint
                )
            ) {

                $this->fail(
                    'checkout',
                    'Your order details have changed. Please review your shopping bag and confirm the updated total.'
                );
            }

            /*
            |--------------------------------------------------------------------------
            | Validate Order Total
            |--------------------------------------------------------------------------
            */

            if (
                !is_int($calculation['total_minor'])

                || $calculation['total_minor'] <= 0
            ) {

                $this->fail(
                    'checkout',
                    'The order total is invalid.'
                );
            }

            /*
            |--------------------------------------------------------------------------
            | Create Original Cart Snapshot
            |--------------------------------------------------------------------------
            */

            $cartSnapshot = $this->buildCartSnapshot(
                $cart,
                $cartItems,
                $calculation['items']
            );

            /*
            |--------------------------------------------------------------------------
            | Server-Controlled Reservation Deadline
            |--------------------------------------------------------------------------
            */

            $reservationMinutes = (int) config(
                'checkout.reservation_minutes',
                30
            );

            if (
                $reservationMinutes < 1
                || $reservationMinutes > 1440
            ) {

                throw new LogicException(
                    'Invalid inventory reservation duration.'
                );
            }

            $expiresAt = now()->addMinutes(
                $reservationMinutes
            );

            /*
            |--------------------------------------------------------------------------
            | Create Order
            |--------------------------------------------------------------------------
            */

            $order = $this->storeOrder(
                $customer,
                $calculation,
                $checkoutToken,
                $checkoutFingerprint,
                $customerNote,
                $expiresAt,
                $cartSnapshot
            );

            /*
            |--------------------------------------------------------------------------
            | Save Historical Order Items
            |--------------------------------------------------------------------------
            */

            $this->storeOrderItems(
                $order,
                $calculation['items']
            );

            /*
            |--------------------------------------------------------------------------
            | Save Delivery Address
            |--------------------------------------------------------------------------
            */

            $this->storeOrderAddress(
                $order,
                $calculation['address']
            );

            /*
            |--------------------------------------------------------------------------
            | Reserve Inventory
            |--------------------------------------------------------------------------
            */

            $this->inventoryService
                ->reserveOrder($order);

            /*
            |--------------------------------------------------------------------------
            | Record Order History
            |--------------------------------------------------------------------------
            */

            $this->statusService
                ->recordOrderCreated($order);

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
    | Build Cart Snapshot
    |--------------------------------------------------------------------------
    */

   private function buildCartSnapshot(
    Cart $cart,
    Collection $cartItems,
    array $orderItems
): array {

    if (DB::transactionLevel() < 1) {

        throw new LogicException(
            'Cart snapshots require an active transaction.'
        );
    }

    $snapshotItems = [];

    $cartQuantities = [];

    $orderQuantities = [];

    $seenItemIds = [];

    foreach ($cartItems as $cartItem) {

        $itemId = (int) $cartItem->id;

        $variantId = (int)
            $cartItem->product_variant_id;

        $quantity = (int)
            $cartItem->quantity;

        $removedQuantityTotal = filter_var(
            $cartItem->removed_quantity_total,
            FILTER_VALIDATE_INT,
            [
                'options' => [
                    'min_range' => 0,
                ],
            ]
        );

        if (
            $itemId < 1

            || $variantId < 1

            || $quantity < 1

            || $removedQuantityTotal === false

            || (int) $cartItem->cart_id
                !== (int) $cart->id

            || isset($seenItemIds[$itemId])
        ) {

            throw new LogicException(
                'Invalid shopping bag snapshot.'
            );
        }

        $seenItemIds[$itemId] = true;

        $snapshotItems[] = [

            'cart_item_id' => $itemId,

            'product_variant_id' => $variantId,

            'quantity' => $quantity,

            'removed_quantity_total' =>
                $removedQuantityTotal,

        ];

        $cartQuantities[$variantId] =
            ($cartQuantities[$variantId] ?? 0)
            + $quantity;
    }

    foreach ($orderItems as $orderItem) {

        $variantId = (int)
            $orderItem['product_variant_id'];

        $quantity = (int)
            $orderItem['quantity'];

        if (
            $variantId < 1
            || $quantity < 1
        ) {

            throw new LogicException(
                'Invalid order item snapshot.'
            );
        }

        $orderQuantities[$variantId] =
            ($orderQuantities[$variantId] ?? 0)
            + $quantity;
    }

    ksort($cartQuantities);

    ksort($orderQuantities);

    if (
        empty($snapshotItems)

        || $cartQuantities !== $orderQuantities
    ) {

        throw new LogicException(
            'Shopping bag snapshot does not match order items.'
        );
    }

    return [

        'version' => 2,

        'cart_id' => (int) $cart->id,

        'captured_at' => now()->toIso8601String(),

        'items' => $snapshotItems,

    ];
}
    /*
    |--------------------------------------------------------------------------
    | Lock Customer Account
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
            !$customer

            || !$customer->is_active

            || !$customer->isCustomer()

            || !$customer->hasVerifiedEmail()
        ) {

            $this->fail(
                'customer',
                'Your account is not eligible to place orders.'
            );
        }

        if (
            (int) $customer->security_version
            !== (int) $user->security_version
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
    | Store Main Order Record
    |--------------------------------------------------------------------------
    */

    private function storeOrder(
        User $customer,
        array $calculation,
        string $checkoutToken,
        string $checkoutFingerprint,
        ?string $customerNote,
        \DateTimeInterface $expiresAt,
        array $cartSnapshot
    ): Order {

        $shipping = $calculation['shipping'];

        $order = new Order();

        $order->forceFill([

            'order_number' =>
                $this->numberService->generate(),

            'public_id' =>
                $this->numberService->generatePublicId(),

            'checkout_token' => $checkoutToken,

            'checkout_fingerprint' => $checkoutFingerprint,

            'user_id' => $customer->id,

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
                ShippingMode::from($shipping['mode']),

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

            'customer_note' => $customerNote,

            'expires_at' => $expiresAt,

            /*
             * Internal post-payment tracking.
             */

            'cart_snapshot' => $cartSnapshot,

            'cart_cleaned_at' => null,

            'confirmation_email_sent_at' => null,

            'confirmation_email_claimed_at' => null,

            'confirmation_email_next_attempt_at' => null,

            'confirmation_email_attempts' => 0,

            'confirmation_email_error' => null,

        ]);

        $order->saveOrFail();

        return $order;
    }

    /*
    |--------------------------------------------------------------------------
    | Store Historical Order Items
    |--------------------------------------------------------------------------
    */

    private function storeOrderItems(
        Order $order,
        array $items
    ): void {

        foreach ($items as $item) {

            $orderItem = new OrderItem();

            $orderItem->forceFill([

                'order_id' => $order->id,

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
    | Store Historical Delivery Address
    |--------------------------------------------------------------------------
    */

    private function storeOrderAddress(
        Order $order,
        array $address
    ): void {

        $orderAddress = new OrderAddress();

        $orderAddress->forceFill([

            'order_id' => $order->id,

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
    | Generate Checkout Fingerprint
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
    (int) $calculation['shipping_fee_minor'],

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

            'customer_note' => $customerNote,

        ];

        return hash(

            'sha256',

            json_encode(
                $payload,

                JSON_UNESCAPED_UNICODE
                | JSON_UNESCAPED_SLASHES
                | JSON_THROW_ON_ERROR
            )
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Normalize Customer Note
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
    | Country Name Snapshot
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
    | Validation Failure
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