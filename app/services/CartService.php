<?php

namespace App\Services;

use App\Models\Cart;
use App\Models\User;
use App\Models\CartItem;
use App\Models\ProductVariant;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CartService
{
    private const MAX_QUANTITY = 100;

    /*
    |--------------------------------------------------------------------------
    | Retrieve Guest Shopping Bag Token
    |--------------------------------------------------------------------------
    */

    public function guestCartToken(): ?string
    {
        $token = session()->get('vtb_cart_token');

        if (
            !is_string($token) ||
            !preg_match('/^[a-zA-Z0-9]{64}$/', $token)
        ) {
            return null;
        }

        return $token;
    }

    /*
    |--------------------------------------------------------------------------
    | Validate Customer Account
    |--------------------------------------------------------------------------
    */

    private function validateCustomer(User $user): void
    {
        abort_unless(
            $user->isActive() &&
            $user->isCustomer(),
            403
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Lock Customer Account
    |--------------------------------------------------------------------------
    */

    private function lockCustomer(): ?User
    {
        if (!Auth::check()) {
            return null;
        }

        $user = User::query()
            ->whereKey(Auth::id())
            ->lockForUpdate()
            ->firstOrFail();

        $this->validateCustomer($user);

        return $user;
    }

    /*
    |--------------------------------------------------------------------------
    | Lock Current Shopping Bag
    |--------------------------------------------------------------------------
    */

    private function lockCart(Cart $cart): Cart
    {
        $customer = $this->lockCustomer();

        $query = Cart::query()
            ->whereKey($cart->id);

        if ($customer) {

            $query->where(
                'user_id',
                $customer->id
            );

        } else {

            $token = $this->guestCartToken();

            abort_unless($token, 404);

            $query
                ->whereNull('user_id')
                ->where('session_token', $token);
        }

        return $query
            ->lockForUpdate()
            ->firstOrFail();
    }

    /*
    |--------------------------------------------------------------------------
    | Merge Guest Shopping Bag Into Customer Account
    |--------------------------------------------------------------------------
    */

    public function mergeGuestCart(User $user): array
    {
        abort_unless(
            Auth::check() &&
            (int) Auth::id() === (int) $user->id,
            403
        );

        $this->validateCustomer($user);

        $guestToken = $this->guestCartToken();

        if (!$guestToken) {

            return [
                'merged' => false,
                'warnings' => [],
            ];
        }

        $result = DB::transaction(function () use (
            $user,
            $guestToken
        ) {

            $lockedUser = User::query()
                ->whereKey($user->id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->validateCustomer($lockedUser);

            $guestCart = Cart::query()
                ->whereNull('user_id')
                ->where('session_token', $guestToken)
                ->lockForUpdate()
                ->first();

            if (!$guestCart) {

                return [
                    'merged' => false,
                    'warnings' => [],
                ];
            }

            $customerCart = Cart::firstOrCreate([
                'user_id' => $lockedUser->id,
            ]);

            $customerCart = Cart::query()
                ->whereKey($customerCart->id)
                ->where('user_id', $lockedUser->id)
                ->lockForUpdate()
                ->firstOrFail();

            $guestItems = $guestCart->items()
                ->orderBy('product_variant_id')
                ->lockForUpdate()
                ->get();

            $customerItems = $customerCart->items()
                ->orderBy('product_variant_id')
                ->lockForUpdate()
                ->get()
                ->keyBy('product_variant_id');

            /*
            |--------------------------------------------------------------------------
            | Lock Product Variants In Consistent Order
            |--------------------------------------------------------------------------
            */

            $variantIds = $guestItems
                ->pluck('product_variant_id')
                ->unique()
                ->sort()
                ->values()
                ->all();

            $variants = ProductVariant::query()
                ->with('product.category')
                ->whereIn('id', $variantIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $warnings = [];

            foreach ($guestItems as $guestItem) {

                $variant = $variants->get(
                    $guestItem->product_variant_id
                );

                if (!$variant) {

                    $warnings[] =
                        'A product in your guest bag is no longer available.';

                    continue;
                }

                $product = $variant->product;

                $productName = $product?->name
                    ?? 'Unavailable product';

                $label = $productName
                    . ' — '
                    . $variant->color
                    . ' / '
                    . $variant->size;

                $existingItem = $customerItems->get(
                    $variant->id
                );

                $existingQuantity = (int) (
                    $existingItem?->quantity ?? 0
                );

                $guestQuantity = max(
                    0,
                    (int) $guestItem->quantity
                );

                if ($guestQuantity === 0) {
                    continue;
                }

                $requestedQuantity =
                    $existingQuantity + $guestQuantity;

                $availableStock =
                    $this->availableStock($variant);

                $available = (
                    $this->isVariantSellable($variant) &&
                    $availableStock > 0
                );

                /*
                |--------------------------------------------------------------------------
                | Preserve Unavailable Products For Review
                |--------------------------------------------------------------------------
                */

                if (!$available) {

                    $finalQuantity = min(
                        self::MAX_QUANTITY,
                        $requestedQuantity
                    );

                    $warnings[] =
                        "{$label} is currently unavailable. "
                        . "Please review your shopping bag.";

                } else {

                    $maximumQuantity = min(
                        self::MAX_QUANTITY,
                        $availableStock
                    );

                    $finalQuantity = min(
                        $requestedQuantity,
                        $maximumQuantity
                    );

                    if (
                        $finalQuantity < $requestedQuantity
                    ) {

                        $warnings[] =
                            "{$label}: quantity adjusted from "
                            . "{$requestedQuantity} to "
                            . "{$finalQuantity} due to availability "
                            . "or purchase limits.";
                    }
                }

                if ($finalQuantity < 1) {
                    continue;
                }

                if ($existingItem) {

                    $existingItem->update([
                        'quantity' => $finalQuantity,
                    ]);

                } else {

                    $customerCart->items()->create([
                        'product_variant_id' => $variant->id,
                        'quantity' => $finalQuantity,
                    ]);
                }
            }

            $customerCart->touch();

            /*
            |--------------------------------------------------------------------------
            | Remove Successfully Merged Guest Cart
            |--------------------------------------------------------------------------
            */

            $guestCart->delete();

            return [
                'merged' => true,
                'warnings' => $warnings,
            ];

        }, 3);

        session()->forget('vtb_cart_token');

        return $result;
    }

    /*
    |--------------------------------------------------------------------------
    | Retrieve Customer Or Guest Cart
    |--------------------------------------------------------------------------
    */

    public function getCart(bool $create = true): ?Cart
    {
        if (Auth::check()) {

            $user = Auth::user();

            $this->validateCustomer($user);

            $attributes = [
                'user_id' => $user->id,
            ];

            return $create
                ? Cart::firstOrCreate($attributes)
                : Cart::where($attributes)->first();
        }

        $token = $this->guestCartToken();

        if (!$token) {

            if (!$create) {
                return null;
            }

            $token = Str::random(64);

            session()->put(
                'vtb_cart_token',
                $token
            );
        }

        $attributes = [
            'session_token' => $token,
            'user_id' => null,
        ];

        return $create
            ? Cart::firstOrCreate($attributes)
            : Cart::where($attributes)->first();
    }

    /*
    |--------------------------------------------------------------------------
    | Determine Whether Variant Can Be Sold
    |--------------------------------------------------------------------------
    */

    private function isVariantSellable(
        ProductVariant $variant
    ): bool {

        $product = $variant->product;

        return (
            $variant->is_active &&
            $product &&
            $product->is_active &&
            $product->category?->is_active
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Retrieve Reservation-Aware Stock
    |--------------------------------------------------------------------------
    */

    private function availableStock(
        ProductVariant $variant
    ): int {

        $stock = (int) $variant->stock;

        $reserved = (int) $variant->reserved_stock;

        /*
        |--------------------------------------------------------------------------
        | Fail Closed If Inventory Is Inconsistent
        |--------------------------------------------------------------------------
        */

        if (
            $stock < 0 ||
            $reserved < 0 ||
            $reserved > $stock
        ) {

            report(new \LogicException(
                "Invalid inventory balance for variant {$variant->id}."
            ));

            return 0;
        }

        return (int) $variant->available_stock;
    }

    /*
    |--------------------------------------------------------------------------
    | Load Product Variant
    |--------------------------------------------------------------------------
    */

    private function getAvailableVariant(
        int $variantId
    ): ProductVariant {

        $variant = ProductVariant::query()
            ->with('product.category')
            ->whereKey($variantId)
            ->lockForUpdate()
            ->first();

        if (
            !$variant ||
            !$this->isVariantSellable($variant)
        ) {

            throw ValidationException::withMessages([
                'product_variant_id' =>
                    'This product is no longer available.',
            ]);
        }

        return $variant;
    }

    /*
    |--------------------------------------------------------------------------
    | Validate Requested Quantity
    |--------------------------------------------------------------------------
    */

    private function validateQuantity(
        ProductVariant $variant,
        int $quantity
    ): void {

        if (
            $quantity < 1 ||
            $quantity > self::MAX_QUANTITY
        ) {

            throw ValidationException::withMessages([
                'quantity' =>
                    'Please select a quantity between 1 and '
                    . self::MAX_QUANTITY . '.',
            ]);
        }

        $availableStock =
            $this->availableStock($variant);

        if ($availableStock < $quantity) {

            throw ValidationException::withMessages([
                'quantity' => $availableStock > 0

                    ? "Only {$availableStock} item(s) are currently available."

                    : 'This product is currently unavailable.',
            ]);
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Add Product To Cart
    |--------------------------------------------------------------------------
    */

    public function add(
        int $variantId,
        int $quantity = 1
    ): array {

        if (
            $quantity < 1 ||
            $quantity > self::MAX_QUANTITY
        ) {

            throw ValidationException::withMessages([
                'quantity' => 'Invalid product quantity.',
            ]);
        }

        $cart = $this->getCart();

        DB::transaction(function () use (
            $cart,
            $variantId,
            $quantity
        ) {

            $lockedCart = $this->lockCart($cart);

            $item = $lockedCart->items()
                ->where('product_variant_id', $variantId)
                ->lockForUpdate()
                ->first();

            $variant = $this->getAvailableVariant(
                $variantId
            );

            $newQuantity = $item

                ? (int) $item->quantity + $quantity

                : $quantity;

            $this->validateQuantity(
                $variant,
                $newQuantity
            );

            if ($item) {

                $item->update([
                    'quantity' => $newQuantity,
                ]);

            } else {

                $lockedCart->items()->create([
                    'product_variant_id' => $variantId,
                    'quantity' => $newQuantity,
                ]);
            }

            $lockedCart->touch();

        }, 3);

        return $this->summary();
    }

    /*
    |--------------------------------------------------------------------------
    | Update Cart Item Quantity
    |--------------------------------------------------------------------------
    */

    public function update(
        int $itemId,
        int $quantity
    ): array {

        $cart = $this->getCart(false);

        abort_unless($cart, 404);

        DB::transaction(function () use (
            $cart,
            $itemId,
            $quantity
        ) {

            $lockedCart = $this->lockCart($cart);

            $item = $lockedCart->items()
                ->whereKey($itemId)
                ->lockForUpdate()
                ->firstOrFail();

            $variant = $this->getAvailableVariant(
                $item->product_variant_id
            );

            $this->validateQuantity(
                $variant,
                $quantity
            );

            $item->update([
                'quantity' => $quantity,
            ]);

            $lockedCart->touch();

        }, 3);

        return $this->summary();
    }

    /*
    |--------------------------------------------------------------------------
    | Remove Cart Item
    |--------------------------------------------------------------------------
    */

    public function remove(int $itemId): array
    {
        $cart = $this->getCart(false);

        abort_unless($cart, 404);

        DB::transaction(function () use (
            $cart,
            $itemId
        ) {

            $lockedCart = $this->lockCart($cart);

            $item = $lockedCart->items()
                ->whereKey($itemId)
                ->lockForUpdate()
                ->firstOrFail();

            $item->delete();

            $lockedCart->touch();

        }, 3);

        return $this->summary();
    }

    /*
    |--------------------------------------------------------------------------
    | Clear Shopping Bag
    |--------------------------------------------------------------------------
    */

    public function clear(): array
    {
        $cart = $this->getCart(false);

        if (!$cart) {
            return $this->emptySummary();
        }

        DB::transaction(function () use ($cart) {

            $lockedCart = $this->lockCart($cart);

            $lockedCart->items()->delete();

            $lockedCart->touch();

        }, 3);

        return $this->summary();
    }

    /*
    |--------------------------------------------------------------------------
    | Convert Decimal Price To Kobo
    |--------------------------------------------------------------------------
    */

    private function toMinorUnits(
        string $amount
    ): int {

        $amount = trim($amount);

        if (!preg_match(
            '/^\d+(?:\.\d{1,2})?$/',
            $amount
        )) {

            throw new \UnexpectedValueException(
                'Invalid product price.'
            );
        }

        $parts = explode('.', $amount, 2);

        $wholeString = ltrim($parts[0], '0');

        $wholeString = $wholeString === ''
            ? '0'
            : $wholeString;

        $fraction = (int) str_pad(
            $parts[1] ?? '0',
            2,
            '0',
            STR_PAD_RIGHT
        );

        $maximumWhole = (string) intdiv(
            PHP_INT_MAX - $fraction,
            100
        );

        if (
            strlen($wholeString) > strlen($maximumWhole) ||
            (
                strlen($wholeString) === strlen($maximumWhole) &&
                strcmp($wholeString, $maximumWhole) > 0
            )
        ) {

            throw new \OverflowException(
                'Product price exceeds the supported amount.'
            );
        }

        return ((int) $wholeString * 100)
            + $fraction;
    }

    /*
    |--------------------------------------------------------------------------
    | Calculate Line Total Safely
    |--------------------------------------------------------------------------
    */

    private function calculateLineTotal(
        int $unitPrice,
        int $quantity
    ): int {

        if (
            $unitPrice < 0 ||
            $quantity < 0
        ) {

            throw new \UnexpectedValueException(
                'Invalid shopping bag amount.'
            );
        }

        if (
            $quantity > 0 &&
            $unitPrice > intdiv(PHP_INT_MAX, $quantity)
        ) {

            throw new \OverflowException(
                'Shopping bag line total exceeds the supported amount.'
            );
        }

        return $unitPrice * $quantity;
    }

    /*
    |--------------------------------------------------------------------------
    | Format Minor Units
    |--------------------------------------------------------------------------
    */

    private function formatMoney(int $amount): string
    {
        $whole = intdiv($amount, 100);

        $fraction = $amount % 100;

        return config('store.currency.symbol', '₦')

            . number_format($whole, 0, '.', ',')

            . '.'

            . str_pad(
                (string) $fraction,
                2,
                '0',
                STR_PAD_LEFT
            );
    }

    /*
    |--------------------------------------------------------------------------
    | Retrieve Trusted Product Price
    |--------------------------------------------------------------------------
    */

    private function getVariantPrice(
        ProductVariant $variant
    ): int {

        $product = $variant->product;

        if (!$product) {

            throw new \UnexpectedValueException(
                'The product is no longer available.'
            );
        }

        /*
        |--------------------------------------------------------------------------
        | Variant-Specific Price Takes Priority
        |--------------------------------------------------------------------------
        */

        if ($variant->price !== null) {

            return $this->toMinorUnits(
                (string) $variant->price
            );
        }

        $regularPrice = $this->toMinorUnits(
            (string) $product->price
        );

        if ($product->sale_price !== null) {

            $salePrice = $this->toMinorUnits(
                (string) $product->sale_price
            );

            if ($salePrice < $regularPrice) {

                return $salePrice;
            }
        }

        return $regularPrice;
    }

    /*
    |--------------------------------------------------------------------------
    | Generate Shopping Bag Summary
    |--------------------------------------------------------------------------
    */

    public function summary(): array
    {
        $cart = $this->getCart(false);

        if (!$cart) {
            return $this->emptySummary();
        }

        $cart->load([
            'items.variant.product.category',
            'items.variant.product.images',
        ]);

        $items = [];

        $subtotal = 0;

        $itemCount = 0;

        $hasUnavailableItems = false;

        foreach ($cart->items as $item) {

            $variant = $item->variant;

            $product = $variant?->product;

            $quantity = max(
                0,
                (int) $item->quantity
            );

            $itemCount += $quantity;

            /*
            |--------------------------------------------------------------------------
            | Reservation-Aware Availability
            |--------------------------------------------------------------------------
            */

            $sellable = $variant
                && $this->isVariantSellable($variant);

            $availableStock = $sellable

                ? $this->availableStock($variant)

                : 0;

            $maximumQuantity = min(
                self::MAX_QUANTITY,
                $availableStock
            );

            $available = (
                $sellable &&
                $quantity > 0 &&
                $quantity <= $maximumQuantity
            );

            $availabilityMessage = null;

            if (!$available) {

                $hasUnavailableItems = true;

                if (!$sellable) {

                    $availabilityMessage =
                        'This product is no longer available.';

                } elseif ($availableStock === 0) {

                    $availabilityMessage =
                        'This product is currently unavailable.';

                } elseif ($quantity > $maximumQuantity) {

                    $availabilityMessage =
                        "Only {$maximumQuantity} item(s) are currently available.";

                } else {

                    $availabilityMessage =
                        'Please select a valid quantity.';
                }
            }

            /*
            |--------------------------------------------------------------------------
            | Trusted Product Pricing
            |--------------------------------------------------------------------------
            */

            $unitPrice = ($variant && $product)

                ? $this->getVariantPrice($variant)

                : 0;

            $lineTotal = $this->calculateLineTotal(
                $unitPrice,
                $quantity
            );

            if ($lineTotal > PHP_INT_MAX - $subtotal) {

                throw new \OverflowException(
                    'Shopping bag subtotal exceeds the supported amount.'
                );
            }

            $subtotal += $lineTotal;

            /*
            |--------------------------------------------------------------------------
            | Find Exact Colour Photograph
            |--------------------------------------------------------------------------
            */

            $image = null;

            if ($product && $variant) {

                $image = $product->images
                    ->filter(function ($image) use ($variant) {

                        return strcasecmp(
                            $image->color ?? '',
                            $variant->color ?? ''
                        ) === 0;

                    })
                    ->sortBy('sort_order')
                    ->first();
            }

            $items[] = [

                'id' => $item->id,

                'product_id' => $product?->id,

                'variant_id' => $variant?->id,

                'name' => $product?->name
                    ?? 'Unavailable product',

                'slug' => $product?->slug,

                'sku' => $variant?->sku,

                'color' => $variant?->color,

                'color_hex' => $variant?->color_hex,

                'size' => $variant?->size,

                'quantity' => $quantity,

                /*
                |--------------------------------------------------------------------------
                | Preserve Existing Frontend Response
                |--------------------------------------------------------------------------
                |
                | The stock field now represents available stock,
                | not physical warehouse stock.
                |
                */

                'stock' => $availableStock,

                'available_stock' => $availableStock,

                'max_quantity' => $maximumQuantity,

                'availability_message' =>
                    $availabilityMessage,

                'image' => $image?->url,

                'unit_price_minor' => $unitPrice,

                'unit_price_formatted' =>
                    $this->formatMoney($unitPrice),

                'line_total_minor' => $lineTotal,

                'line_total_formatted' =>
                    $this->formatMoney($lineTotal),

                'available' => (bool) $available,

                'url' => ($product && $variant)

                    ? route('shop.show', [
                        'product' => $product->slug,
                        'color' => $variant->color,
                    ])

                    : null,

            ];
        }

        /*
        |--------------------------------------------------------------------------
        | Checkout Limits
        |--------------------------------------------------------------------------
        */

        $maximumItems = (int) config(
            'checkout.maximum_items',
            100
        );

        $maximumDistinctItems = (int) config(
            'checkout.maximum_distinct_items',
            50
        );

        $exceedsCheckoutLimits = (
            $itemCount > $maximumItems ||
            count($items) > $maximumDistinctItems
        );

        $checkoutMessage = null;

        if ($hasUnavailableItems) {

            $checkoutMessage =
                'Please review unavailable products in your shopping bag.';

        } elseif ($exceedsCheckoutLimits) {

            $checkoutMessage =
                'Your shopping bag exceeds the maximum checkout quantity.';

        } elseif ($subtotal <= 0 && count($items) > 0) {

            $checkoutMessage =
                'Your shopping bag requires review before checkout.';
        }

        return [

            'items' => $items,

            'item_count' => $itemCount,

            'subtotal_minor' => $subtotal,

            'subtotal_formatted' =>
                $this->formatMoney($subtotal),

            'currency' =>
                config('store.currency.code', 'NGN'),

            'has_unavailable_items' =>
                $hasUnavailableItems,

            'exceeds_checkout_limits' =>
                $exceedsCheckoutLimits,

            'checkout_message' =>
                $checkoutMessage,

            'can_checkout' => (
                count($items) > 0 &&
                !$hasUnavailableItems &&
                !$exceedsCheckoutLimits &&
                $subtotal > 0
            ),

        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Empty Shopping Bag
    |--------------------------------------------------------------------------
    */

    private function emptySummary(): array
    {
        return [

            'items' => [],

            'item_count' => 0,

            'subtotal_minor' => 0,

            'subtotal_formatted' =>
                $this->formatMoney(0),

            'currency' =>
                config('store.currency.code', 'NGN'),

            'has_unavailable_items' => false,

            'exceeds_checkout_limits' => false,

            'checkout_message' => null,

            'can_checkout' => false,

        ];
    }
}