<?php

namespace App\Services;

use App\Models\Product;
use Illuminate\Support\Collection;

class WishlistProductService
{
    /**
     * Retrieve publicly available wishlist products.
     */
    public function getProducts(array $productIds): Collection
    {
        $ids = collect($productIds)
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0)
            ->unique()
            ->take(config('wishlist.maximum_items', 100))
            ->values();

        if ($ids->isEmpty()) {
            return collect();
        }

        $products = Product::query()
            ->whereIn('id', $ids->all())
            ->where('is_active', true)
            ->whereHas('category', function ($query) {
                $query->where('is_active', true);
            })
            ->with([
                'category',
                'primaryImage',
                'images',
                'variants' => function ($query) {
                    $query->where('is_active', true);
                },
            ])
            ->get()
            ->keyBy('id');

        return $ids
            ->map(fn ($id) => $products->get($id))
            ->filter()
            ->map(fn (Product $product) => $this->formatProduct($product))
            ->values();
    }

    /**
     * Prepare product information for wishlist cards.
     */
    public function formatProduct(Product $product): array
    {
        $variants = $product->variants
            ->filter(fn ($variant) => $variant->is_active)
            ->values();

        $availableVariants = $variants
            ->filter(fn ($variant) => $variant->available_stock > 0)
            ->values();

        $pricingVariants = $availableVariants->isNotEmpty()
            ? $availableVariants
            : $variants;

        $prices = $pricingVariants->map(function ($variant) use ($product) {
            return (float) (
                $variant->price ?? $product->current_price
            );
        });

        $minimumPrice = $prices->isNotEmpty()
            ? $prices->min()
            : (float) $product->current_price;

        $maximumPrice = $prices->isNotEmpty()
            ? $prices->max()
            : (float) $product->current_price;

        $hasPriceRange = $maximumPrice > $minimumPrice;

        $onSale = $product->is_on_sale
            && $pricingVariants->isNotEmpty()
            && $pricingVariants->every(
                fn ($variant) => $variant->price === null
            )
            && $maximumPrice < (float) $product->price;

        $image = $product->primaryImage
            ?? $product->images->first();

        $colors = $variants
            ->filter(fn ($variant) => filled($variant->color))
            ->groupBy('color')
            ->map(function ($items, $color) {
                return [
                    'name' => $color,
                    'hex' => $items->first()->color_hex,
                    'available' => $items->contains(
                        fn ($variant) => $variant->available_stock > 0
                    ),
                ];
            })
            ->values();

        $sizes = $availableVariants
            ->pluck('size')
            ->filter()
            ->unique()
            ->values();

        $isAvailable = $product->is_active
            && $availableVariants->isNotEmpty();

        return [
            'id' => $product->id,

            'name' => $product->name,

            'slug' => $product->slug,

            'category' => $product->category?->name,

            'collection' => $product->collection,

            'image' => $image?->url,

            'image_alt' => $image?->alt_text
                ?: $product->name,

            'price' => $minimumPrice,

            'maximum_price' => $maximumPrice,

            'has_price_range' => $hasPriceRange,

            'price_formatted' => $hasPriceRange
                ? 'From ' . $this->formatPrice($minimumPrice)
                : $this->formatPrice($minimumPrice),

            'original_price_formatted' => $onSale
                ? $this->formatPrice((float) $product->price)
                : null,

            'is_on_sale' => $onSale,

            'discount_percentage' => $onSale
                ? $product->discount_percentage
                : 0,

            'is_new_arrival' => $product->is_new_arrival,

            'in_stock' => $isAvailable,

            'stock_label' => $isAvailable
                ? 'Available to order'
                : 'Currently sold out',

            'colors' => $colors,

            'sizes' => $sizes,

            'url' => route('shop.show', $product->slug),
        ];
    }

    /**
     * Format display prices using store configuration.
     */
    private function formatPrice(float $amount): string
    {
        $symbol = config('store.currency_symbol', '₦');

        return $symbol . number_format(
            $amount,
            2,
            '.',
            ','
        );
    }
}