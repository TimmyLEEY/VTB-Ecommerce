<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProductVariant extends Model
{
    use HasFactory;

    protected $fillable = [
        'product_id',
        'size',
        'color',
        'color_hex',
        'sku',
        'stock',
        'low_stock_threshold',
        'price',
        'is_active',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'stock' => 'integer',
        'low_stock_threshold' => 'integer',
        'is_active' => 'boolean',
        'reserved_stock' => 'integer',
    ];

    /*
    |--------------------------------------------------------------------------
    | Product Relationship
    |--------------------------------------------------------------------------
    */

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    /*
    |--------------------------------------------------------------------------
    | Colour-Specific Inventory Image
    |--------------------------------------------------------------------------
    */

    public function getInventoryImageAttribute(): ?ProductImage
    {
        $product = $this->product;

        if (!$product) {
            return null;
        }

        $product->loadMissing('images');

        $images = $product->images;

        $variantColor = mb_strtolower(
            trim((string) $this->color)
        );

        /*
         * Find images matching the variant colour.
         */

        $matchingImages = $images->filter(
            function (ProductImage $image) use ($variantColor) {

                $imageColor = mb_strtolower(
                    trim((string) $image->color)
                );

                return $variantColor !== ''
                    && $imageColor === $variantColor;
            }
        );

        /*
         * Priority:
         *
         * 1. Primary image matching the colour.
         * 2. First image matching the colour.
         * 3. Default primary product image.
         * 4. First available product image.
         * 5. Null (placeholder).
         */

        return $matchingImages->first(
            fn (ProductImage $image) => $image->is_primary
        )
            ?? $matchingImages->first()
            ?? $images->first(
                fn (ProductImage $image) => $image->is_primary
            )
            ?? $images->first();
    }

    /*
    |--------------------------------------------------------------------------
    | Variant Price
    |--------------------------------------------------------------------------
    */

    public function getCurrentPriceAttribute()
    {
        return $this->price
            ?? $this->product->current_price;
    }

    /*
    |--------------------------------------------------------------------------
    | Stock Availability
    |--------------------------------------------------------------------------
    */

    public function getInStockAttribute(): bool
    {
        return $this->is_active
            && $this->available_stock > 0;
    }

    public function getIsLowStockAttribute(): bool
    {
        return $this->available_stock > 0
            && $this->available_stock
                <= $this->low_stock_threshold;
    }

    public function getAvailableStockAttribute(): int
    {
        return max(
            0,
            (int) $this->stock
                - (int) $this->reserved_stock
        );
    }

    public function getIsFullyReservedAttribute(): bool
    {
        return $this->stock > 0
            && $this->available_stock === 0;
    }

    /*
    |--------------------------------------------------------------------------
    | Query Scopes
    |--------------------------------------------------------------------------
    */

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeAvailable(
        Builder $query
    ): Builder {

        return $query
            ->where('is_active', true)
            ->whereColumn(
                'stock',
                '>',
                'reserved_stock'
            );
    }

    /*
    |--------------------------------------------------------------------------
    | Order Relationships
    |--------------------------------------------------------------------------
    */

    public function orderItems(): HasMany
    {
        return $this->hasMany(
            OrderItem::class,
            'product_variant_id'
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Inventory Relationships
    |--------------------------------------------------------------------------
    */

    public function inventoryReservations(): HasMany
    {
        return $this->hasMany(
            InventoryReservation::class,
            'product_variant_id'
        );
    }

    public function inventoryMovements(): HasMany
    {
        return $this->hasMany(
            InventoryMovement::class,
            'product_variant_id'
        );
    }



    /*
|--------------------------------------------------------------------------
| Effective Inventory Status
|--------------------------------------------------------------------------
*/

public function getIsInventoryActiveAttribute(): bool
{
    return $this->is_active
        && ($this->product?->is_active === true);
}

public function getInventoryStatusAttribute(): string
{
    return match (true) {

        !$this->is_inventory_active =>
            'inactive',

        $this->is_fully_reserved =>
            'fully_reserved',

        $this->available_stock <= 0 =>
            'out_of_stock',

        $this->is_low_stock =>
            'low_stock',

        default =>
            'in_stock',
    };
}

/*
|--------------------------------------------------------------------------
| Inventory Status Query Scopes
|--------------------------------------------------------------------------
*/

public function scopeInventoryActive(
    Builder $query
): Builder {

    return $query
        ->where('product_variants.is_active', true)
        ->whereHas(
            'product',
            fn (Builder $product) =>
                $product->where('is_active', true)
        );
}

public function scopeInventoryInactive(
    Builder $query
): Builder {

    return $query
        ->whereHas('product')
        ->where(function (Builder $query) {

            $query
                ->where(
                    'product_variants.is_active',
                    false
                )
                ->orWhereHas(
                    'product',
                    fn (Builder $product) =>
                        $product->where('is_active', false)
                );
        });
}
}