<?php

namespace App\Services;

use App\Models\Address;
use App\Models\Cart;
use App\Models\ProductVariant;
use App\Models\User;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CheckoutCalculationService
{
    public function __construct(
        private readonly ShippingService $shippingService
    ) {
    }

    /*
    |--------------------------------------------------------------------------
    | Standard checkout calculation
    |--------------------------------------------------------------------------
    */

    public function calculate(
        User $user,
        int $addressId,
        ?int $shippingRateId = null
    ): array {

        $customer = $this->validateCustomer($user);

        $address = $this->getAddress(
            $customer,
            $addressId
        );

        $cart = $this->getCart($customer);

        return $this->buildCalculation(
            $customer,
            $address,
            $cart,
            $shippingRateId
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Calculate using transaction-locked records
    |--------------------------------------------------------------------------
    */

    public function calculateFromLockedRecords(
        User $customer,
        Address $address,
        Cart $cart,
        Collection $cartItems,
        Collection $variants,
        Collection $products,
        Collection $categories,
        ?int $shippingRateId = null
    ): array {

        if (DB::transactionLevel() < 1) {

            throw new \LogicException(
                'Locked checkout calculation requires an active database transaction.'
            );
        }

        $this->assertEligibleCustomer($customer);

        $this->assertValidAddress(
            $customer,
            $address
        );

        if (
            (int) $cart->user_id !==
            (int) $customer->id
        ) {

            $this->fail(
                'cart',
                'Invalid customer shopping bag.'
            );
        }

        if ($cartItems->isEmpty()) {

            $this->fail(
                'cart',
                'Your shopping bag is empty.'
            );
        }

        $variantsById = $variants->keyBy('id');

        $productsById = $products->keyBy('id');

        $categoriesById = $categories->keyBy('id');

        /*
        |--------------------------------------------------------------------------
        | Rebuild product relationships using locked records
        |--------------------------------------------------------------------------
        */

        foreach ($productsById as $product) {

            $category = $categoriesById->get(
                $product->category_id
            );

            if (!$category || !$category->is_active) {

                $this->fail(
                    'cart',
                    'A product category is no longer available.'
                );
            }

            if (!$product->is_active || $product->trashed()) {

                $this->fail(
                    'cart',
                    'A product is no longer available.'
                );
            }

            $product->setRelation(
                'category',
                $category
            );

            /*
             * Product images are presentation information.
             * They do not determine the payable amount.
             */

            $product->setRelation(
                'images',
                $product->images()
                    ->orderBy('sort_order')
                    ->orderBy('id')
                    ->get()
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Attach locked products to variants
        |--------------------------------------------------------------------------
        */

        foreach ($variantsById as $variant) {

            $product = $productsById->get(
                $variant->product_id
            );

            if (!$product || !$variant->is_active) {

                $this->fail(
                    'cart',
                    'A selected product variant is unavailable.'
                );
            }

            $variant->setRelation(
                'product',
                $product
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Attach locked variants to shopping bag items
        |--------------------------------------------------------------------------
        */

        foreach ($cartItems as $cartItem) {

            if (
                (int) $cartItem->cart_id !==
                (int) $cart->id
            ) {

                throw new \LogicException(
                    'A checkout item does not belong to the locked cart.'
                );
            }

            $variant = $variantsById->get(
                $cartItem->product_variant_id
            );

            if (!$variant) {

                $this->fail(
                    'cart',
                    'A selected product is no longer available.'
                );
            }

            $cartItem->setRelation(
                'variant',
                $variant
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Attach locked shopping bag items
        |--------------------------------------------------------------------------
        */

        $cart->setRelation(
            'items',
            $cartItems
                ->sortBy('id')
                ->values()
        );

        /*
        |--------------------------------------------------------------------------
        | Calculate without reloading financial records
        |--------------------------------------------------------------------------
        */

        return $this->buildCalculation(
            $customer,
            $address,
            $cart,
            $shippingRateId
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Shared checkout calculation engine
    |--------------------------------------------------------------------------
    */

    private function buildCalculation(
        User $customer,
        Address $address,
        Cart $cart,
        ?int $shippingRateId = null
    ): array {

        $this->assertEligibleCustomer($customer);

        $this->assertValidAddress(
            $customer,
            $address
        );

        if (
            (int) $cart->user_id !==
            (int) $customer->id
        ) {

            $this->fail(
                'cart',
                'Invalid shopping bag.'
            );
        }

        $calculation = $this->calculateItems($cart);

        $currency = $this->getCurrency();

        /*
        |--------------------------------------------------------------------------
        | Validate selected delivery method
        |--------------------------------------------------------------------------
        */

        $shipping = $this->shippingService
            ->validateSelection(

                strtoupper(trim($address->country_code)),

                $address->state,

                $address->city,

                $calculation['subtotal_minor'],

                $shippingRateId,

                $currency

            );

        $shippingFee = $this->validateMinorAmount(
            $shipping['shipping_fee_minor']
        );

        if (
            !isset($shipping['currency']) ||
            $shipping['currency'] !== $currency
        ) {

            throw new \LogicException(
                'Shipping currency does not match checkout currency.'
            );
        }

        if (!in_array(
            $shipping['mode'],
            ['manual', 'automatic'],
            true
        )) {

            throw new \LogicException(
                'Invalid checkout shipping mode.'
            );
        }

        if (
            $shipping['mode'] === 'manual' &&
            $shippingFee !== 0
        ) {

            throw new \LogicException(
                'Manual delivery must not include a checkout shipping charge.'
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Discounts and taxes
        |--------------------------------------------------------------------------
        |
        | Coupon and tax functionality will be integrated later.
        |
        */

        $discount = 0;

        $tax = 0;

        $subtotal = $calculation['subtotal_minor'];

        if ($discount > $subtotal) {

            throw new \LogicException(
                'Checkout discount exceeds subtotal.'
            );
        }

        $total = $this->safeAdd(
            $subtotal - $discount,
            $shippingFee
        );

        $total = $this->safeAdd(
            $total,
            $tax
        );

        if ($total <= 0) {

            $this->fail(
                'checkout',
                'The order total must be greater than zero.'
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Return trusted checkout information
        |--------------------------------------------------------------------------
        */

        return [

            'customer' => [

                'id' => $customer->id,

                'name' => $customer->name,

                'email' => $customer->email,

                'phone' => $address->phone,

            ],

            'cart_id' => $cart->id,

            'address' => $this->formatAddress(
                $address
            ),

            'items' => $calculation['items'],

            'item_count' =>
                $calculation['item_count'],

            'distinct_item_count' =>
                $calculation['distinct_item_count'],

            'currency' => $currency,

            'shipping' => $shipping,

            'subtotal_minor' => $subtotal,

            'discount_minor' => $discount,

            'shipping_fee_minor' => $shippingFee,

            'tax_minor' => $tax,

            'total_minor' => $total,

            'subtotal_formatted' =>
                $this->formatMoney($subtotal),

            'discount_formatted' =>
                $this->formatMoney($discount),

            'shipping_fee_formatted' =>
                $shipping['mode'] === 'manual'

                    ? 'Arranged separately'

                    : $this->formatMoney($shippingFee),

            'tax_formatted' =>
                $this->formatMoney($tax),

            'total_formatted' =>
                $this->formatMoney($total),

        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Retrieve delivery options
    |--------------------------------------------------------------------------
    */

    public function getShippingOptions(
        User $user,
        int $addressId
    ): array {

        $customer = $this->validateCustomer($user);

        $address = $this->getAddress(
            $customer,
            $addressId
        );

        $cart = $this->getCart($customer);

        $calculation = $this->calculateItems($cart);

        $currency = $this->getCurrency();

        $options = $this->shippingService
            ->getOptions(

                strtoupper(trim($address->country_code)),

                $address->state,

                $address->city,

                $calculation['subtotal_minor'],

                $currency

            );

        return [

            'address' => $this->formatAddress(
                $address
            ),

            'currency' => $currency,

            'item_count' =>
                $calculation['item_count'],

            'subtotal_minor' =>
                $calculation['subtotal_minor'],

            'subtotal_formatted' =>
                $this->formatMoney(
                    $calculation['subtotal_minor']
                ),

            'shipping' => $options,

        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Retrieve and validate customer
    |--------------------------------------------------------------------------
    */

    private function validateCustomer(
        User $user
    ): User {

        $customer = User::query()
            ->whereKey($user->id)
            ->first();

        if (!$customer) {

            $this->fail(
                'customer',
                'Your account is not eligible for checkout.'
            );
        }

        $this->assertEligibleCustomer($customer);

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
    | Validate customer without reloading database records
    |--------------------------------------------------------------------------
    */

    private function assertEligibleCustomer(
        User $customer
    ): void {

        if (
            !$customer->exists ||
            !$customer->is_active ||
            !$customer->isCustomer()
        ) {

            $this->fail(
                'customer',
                'Your account is not eligible for checkout.'
            );
        }

        if (!$customer->hasVerifiedEmail()) {

            $this->fail(
                'customer',
                'Please verify your email address before placing an order.'
            );
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Retrieve customer-owned delivery address
    |--------------------------------------------------------------------------
    */

    private function getAddress(
        User $user,
        int $addressId
    ): Address {

        $address = Address::query()
            ->where('user_id', $user->id)
            ->whereKey($addressId)
            ->first();

        if (!$address) {

            $this->fail(
                'address_id',
                'Please select a valid delivery address.'
            );
        }

        $this->assertValidAddress(
            $user,
            $address
        );

        return $address;
    }

    /*
    |--------------------------------------------------------------------------
    | Validate existing delivery address
    |--------------------------------------------------------------------------
    */

    private function assertValidAddress(
        User $customer,
        Address $address
    ): void {

        if (
            !$address->exists ||
            (int) $address->user_id !==
            (int) $customer->id
        ) {

            $this->fail(
                'address_id',
                'Please select a valid delivery address.'
            );
        }

        if (
            blank($address->recipient_name) ||
            blank($address->phone) ||
            blank($address->country_code) ||
            blank($address->city) ||
            blank($address->address_line_1)
        ) {

            $this->fail(
                'address_id',
                'Your delivery address is incomplete. Please update it before continuing.'
            );
        }

        if (!preg_match(
            '/^[A-Z]{2}$/D',
            strtoupper(trim($address->country_code))
        )) {

            $this->fail(
                'address_id',
                'Your delivery country is invalid.'
            );
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Retrieve authenticated customer's shopping bag
    |--------------------------------------------------------------------------
    */

    private function getCart(
        User $user
    ): Cart {

        $cart = Cart::query()

            ->where('user_id', $user->id)

            ->with([

                'items' => fn ($query) =>
                    $query->orderBy('id'),

                'items.variant.product.category',

                'items.variant.product.images',

            ])

            ->first();

        if (!$cart || $cart->items->isEmpty()) {

            $this->fail(
                'cart',
                'Your shopping bag is empty.'
            );
        }

        return $cart;
    }

    /*
    |--------------------------------------------------------------------------
    | Calculate shopping bag items
    |--------------------------------------------------------------------------
    */

    private function calculateItems(
        Cart $cart
    ): array {

        $maximumItems = (int) config(
            'checkout.maximum_items',
            100
        );

        $maximumDistinctItems = (int) config(
            'checkout.maximum_distinct_items',
            50
        );

        $maximumVariantQuantity = (int) config(
            'checkout.maximum_quantity_per_variant',
            100
        );

        if (
            $maximumItems < 1 ||
            $maximumDistinctItems < 1 ||
            $maximumVariantQuantity < 1
        ) {

            throw new \LogicException(
                'Invalid checkout quantity configuration.'
            );
        }

        if (!$cart->relationLoaded('items')) {

            throw new \LogicException(
                'Checkout cart items must be loaded before calculation.'
            );
        }

        if ($cart->items->isEmpty()) {

            $this->fail(
                'cart',
                'Your shopping bag is empty.'
            );
        }

        if ($cart->items->count() > $maximumDistinctItems) {

            $this->fail(
                'cart',
                'Your shopping bag contains too many different items.'
            );
        }

        $items = [];

        $subtotal = 0;

        $itemCount = 0;

        $seenVariants = [];

        foreach ($cart->items as $cartItem) {

            if (
                (int) $cartItem->cart_id !==
                (int) $cart->id
            ) {

                throw new \LogicException(
                    'Invalid checkout cart item ownership.'
                );
            }

            if (!$cartItem->relationLoaded('variant')) {

                throw new \LogicException(
                    'Checkout product variant has not been loaded.'
                );
            }

            $variant = $cartItem->variant;

            /*
            |--------------------------------------------------------------------------
            | Validate product relationships
            |--------------------------------------------------------------------------
            */

            if (!$variant || !$variant->is_active) {

                $this->fail(
                    'cart',
                    'An item in your shopping bag is no longer available.'
                );
            }

            if (
                (int) $variant->id !==
                (int) $cartItem->product_variant_id
            ) {

                throw new \LogicException(
                    'Checkout variant relationship mismatch.'
                );
            }

            if (!$variant->relationLoaded('product')) {

                throw new \LogicException(
                    'Checkout product has not been loaded.'
                );
            }

            $product = $variant->product;

            if (
                !$product ||
                !$product->is_active ||
                $product->trashed()
            ) {

                $this->fail(
                    'cart',
                    'A product in your shopping bag is no longer available.'
                );
            }

            if (
                (int) $product->id !==
                (int) $variant->product_id
            ) {

                throw new \LogicException(
                    'Checkout product relationship mismatch.'
                );
            }

            if (!$product->relationLoaded('category')) {

                throw new \LogicException(
                    'Checkout product category has not been loaded.'
                );
            }

            $category = $product->category;

            if (!$category || !$category->is_active) {

                $this->fail(
                    'cart',
                    'A product category is no longer available.'
                );
            }

            if (
                (int) $category->id !==
                (int) $product->category_id
            ) {

                throw new \LogicException(
                    'Checkout category relationship mismatch.'
                );
            }

            /*
            |--------------------------------------------------------------------------
            | Prevent duplicate product variants
            |--------------------------------------------------------------------------
            */

            $variantId = (int) $variant->id;

            if (isset($seenVariants[$variantId])) {

                $this->fail(
                    'cart',
                    'Your shopping bag contains duplicate product selections.'
                );
            }

            $seenVariants[$variantId] = true;

            $quantity = (int) $cartItem->quantity;

            $description = sprintf(

                '%s (%s / %s)',

                $product->name,

                $variant->color,

                $variant->size

            );

            /*
            |--------------------------------------------------------------------------
            | Validate requested quantity
            |--------------------------------------------------------------------------
            */

            if (
                $quantity < 1 ||
                $quantity > $maximumVariantQuantity
            ) {

                $this->fail(
                    'cart',
                    "The quantity selected for {$description} is invalid."
                );
            }

            /*
            |--------------------------------------------------------------------------
            | Validate inventory balance
            |--------------------------------------------------------------------------
            */

            $physicalStock = (int) $variant->stock;

            $reservedStock = (int) $variant->reserved_stock;

            if (
                $physicalStock < 0 ||
                $reservedStock < 0 ||
                $reservedStock > $physicalStock
            ) {

                report(new \LogicException(
                    "Invalid inventory balance for variant {$variantId}."
                ));

                $this->fail(
                    'cart',
                    "{$description} is temporarily unavailable."
                );
            }

            $availableStock =
                $physicalStock - $reservedStock;

            if ($availableStock <= 0) {

                $this->fail(
                    'cart',
                    "{$description} is currently out of stock."
                );
            }

            if ($quantity > $availableStock) {

                $this->fail(
                    'cart',
                    "Only {$availableStock} item(s) of {$description} are currently available."
                );
            }

            /*
            |--------------------------------------------------------------------------
            | Server-side product pricing
            |--------------------------------------------------------------------------
            */

            $pricing = $this->getVariantPricing(
                $variant
            );

            $unitPrice =
                $pricing['unit_price_minor'];

            $originalUnitPrice =
                $pricing['original_unit_price_minor'];

            if ($unitPrice <= 0) {

                $this->fail(
                    'cart',
                    "{$description} has an invalid purchase price."
                );
            }

            $lineTotal = $this->safeMultiply(
                $unitPrice,
                $quantity
            );

            $subtotal = $this->safeAdd(
                $subtotal,
                $lineTotal
            );

            $itemCount = $this->safeAdd(
                $itemCount,
                $quantity
            );

            if ($itemCount > $maximumItems) {

                $this->fail(
                    'cart',
                    "Your order cannot contain more than {$maximumItems} items."
                );
            }

            /*
            |--------------------------------------------------------------------------
            | Retrieve colour-specific product image
            |--------------------------------------------------------------------------
            */

            if (!$product->relationLoaded('images')) {

                throw new \LogicException(
                    'Checkout product images have not been loaded.'
                );
            }

            $image = $product->images

                ->filter(fn ($image) =>

                    strcasecmp(

                        $image->color ?? '',

                        $variant->color ?? ''

                    ) === 0

                )

                ->sortBy([

                    ['sort_order', 'asc'],

                    ['id', 'asc'],

                ])

                ->first();

            /*
            |--------------------------------------------------------------------------
            | Build trusted checkout item
            |--------------------------------------------------------------------------
            */

            $items[] = [

                'cart_item_id' => $cartItem->id,

                'product_id' => $product->id,

                'product_variant_id' => $variant->id,

                'product_name' => $product->name,

                'product_slug' => $product->slug,

                'product_sku' => $product->sku,

                'variant_sku' => $variant->sku,

                'category_name' =>
                    $category->name,

                'collection_name' =>
                    $product->collection,

                'color' => $variant->color,

                'color_hex' => $variant->color_hex,

                'size' => $variant->size,

                'quantity' => $quantity,

                'available_stock' => $availableStock,

                'image_path' => $image?->image_path,

                'image_url' => $image?->url,

                'unit_price_minor' => $unitPrice,

                'original_unit_price_minor' =>
                    $originalUnitPrice,

                'subtotal_minor' => $lineTotal,

                'discount_minor' => 0,

                'total_minor' => $lineTotal,

                'unit_price_formatted' =>
                    $this->formatMoney($unitPrice),

                'total_formatted' =>
                    $this->formatMoney($lineTotal),

            ];
        }

        if ($subtotal <= 0 || empty($items)) {

            $this->fail(
                'cart',
                'Your shopping bag does not contain a valid payable order.'
            );
        }

        return [

            'items' => $items,

            'item_count' => $itemCount,

            'distinct_item_count' => count($items),

            'subtotal_minor' => $subtotal,

        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Calculate trusted variant pricing
    |--------------------------------------------------------------------------
    */

    private function getVariantPricing(
        ProductVariant $variant
    ): array {

        if (!$variant->relationLoaded('product')) {

            throw new \LogicException(
                'Product pricing requires a loaded product.'
            );
        }

        $product = $variant->product;

        $regularPrice = $this->toMinorUnits(
            $product->price
        );

        /*
        |--------------------------------------------------------------------------
        | Variant-specific price override
        |--------------------------------------------------------------------------
        */

        if ($variant->price !== null) {

            $variantPrice = $this->toMinorUnits(
                $variant->price
            );

            return [

                'unit_price_minor' => $variantPrice,

                'original_unit_price_minor' => null,

            ];
        }

        /*
        |--------------------------------------------------------------------------
        | Product sale price
        |--------------------------------------------------------------------------
        */

        if ($product->sale_price !== null) {

            $salePrice = $this->toMinorUnits(
                $product->sale_price
            );

            if ($salePrice < $regularPrice) {

                return [

                    'unit_price_minor' => $salePrice,

                    'original_unit_price_minor' =>
                        $regularPrice,

                ];
            }
        }

        return [

            'unit_price_minor' => $regularPrice,

            'original_unit_price_minor' => null,

        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Format delivery address
    |--------------------------------------------------------------------------
    */

    private function formatAddress(
        Address $address
    ): array {

        return [

            'id' => $address->id,

            'label' => $address->label,

            'recipient_name' =>
                $address->recipient_name,

            'phone' => $address->phone,

            'country_code' =>
                strtoupper(trim($address->country_code)),

            'state' => $address->state,

            'city' => $address->city,

            'address_line_1' =>
                $address->address_line_1,

            'address_line_2' =>
                $address->address_line_2,

            'postal_code' => $address->postal_code,

            'landmark' => $address->landmark,

            'is_default' => (bool) $address->is_default,

        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Retrieve supported checkout currency
    |--------------------------------------------------------------------------
    */

    private function getCurrency(): string
    {
        $currency = strtoupper(trim((string) config(
            'checkout.currency',
            'NGN'
        )));

        if ($currency !== 'NGN') {

            throw new \LogicException(
                'Unsupported checkout currency.'
            );
        }

        return $currency;
    }

    /*
    |--------------------------------------------------------------------------
    | Convert decimal prices into integer minor units
    |--------------------------------------------------------------------------
    */

    private function toMinorUnits(
        mixed $amount
    ): int {

        if (
            !is_string($amount) &&
            !is_int($amount)
        ) {

            throw new \LogicException(
                'Invalid monetary value type.'
            );
        }

        $value = trim((string) $amount);

        if (!preg_match(
            '/^(\d+)(?:\.(\d{1,2}))?$/D',
            $value,
            $matches
        )) {

            throw new \LogicException(
                'Invalid monetary value.'
            );
        }

        $whole = ltrim($matches[1], '0');

        $whole = $whole === '' ? '0' : $whole;

        $fraction = str_pad(

            $matches[2] ?? '',

            2,

            '0',

            STR_PAD_RIGHT

        );

        $fractionValue = (int) $fraction;

        $maximumWhole = (string) intdiv(

            PHP_INT_MAX - $fractionValue,

            100

        );

        if (

            strlen($whole) > strlen($maximumWhole)

            ||

            (

                strlen($whole) === strlen($maximumWhole)

                && strcmp($whole, $maximumWhole) > 0

            )

        ) {

            throw new \OverflowException(
                'Monetary value exceeds the supported limit.'
            );
        }

        return ((int) $whole * 100) + $fractionValue;
    }

    /*
    |--------------------------------------------------------------------------
    | Validate existing minor-unit amounts
    |--------------------------------------------------------------------------
    */

    private function validateMinorAmount(
        mixed $amount
    ): int {

        if (is_int($amount) && $amount >= 0) {

            return $amount;
        }

        if (
            is_string($amount) &&
            preg_match('/^\d+$/D', $amount)
        ) {

            $value = ltrim($amount, '0');

            $value = $value === '' ? '0' : $value;

            $maximum = (string) PHP_INT_MAX;

            if (

                strlen($value) < strlen($maximum)

                ||

                (

                    strlen($value) === strlen($maximum)

                    && strcmp($value, $maximum) <= 0

                )

            ) {

                return (int) $value;
            }
        }

        throw new \LogicException(
            'Invalid minor-unit monetary amount.'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Safe financial addition
    |--------------------------------------------------------------------------
    */

    private function safeAdd(
        int $first,
        int $second
    ): int {

        if (
            $first < 0 ||
            $second < 0 ||
            $first > PHP_INT_MAX - $second
        ) {

            throw new \OverflowException(
                'Checkout calculation exceeds the supported limit.'
            );
        }

        return $first + $second;
    }

    /*
    |--------------------------------------------------------------------------
    | Safe financial multiplication
    |--------------------------------------------------------------------------
    */

    private function safeMultiply(
        int $amount,
        int $quantity
    ): int {

        if (
            $amount < 0 ||
            $quantity < 1 ||
            $amount > intdiv(
                PHP_INT_MAX,
                $quantity
            )
        ) {

            throw new \OverflowException(
                'Checkout item calculation exceeds the supported limit.'
            );
        }

        return $amount * $quantity;
    }

    /*
    |--------------------------------------------------------------------------
    | Format money without floating-point calculations
    |--------------------------------------------------------------------------
    */

    private function formatMoney(
        int $amount
    ): string {

        if ($amount < 0) {

            throw new \LogicException(
                'Cannot format a negative checkout amount.'
            );
        }

        $symbol = config(
            'store.currency.symbol',
            '₦'
        );

        $whole = (string) intdiv(
            $amount,
            100
        );

        $fraction = str_pad(

            (string) ($amount % 100),

            2,

            '0',

            STR_PAD_LEFT

        );

        $formattedWhole = preg_replace(

            '/\B(?=(\d{3})+(?!\d))/',

            ',',

            $whole

        );

        return $symbol
            . $formattedWhole
            . '.'
            . $fraction;
    }

    /*
    |--------------------------------------------------------------------------
    | Checkout validation failure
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