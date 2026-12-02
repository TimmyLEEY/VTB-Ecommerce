<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;

class Product extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'category_id',
        'name',
        'slug',
        'sku',
        'description',
        'short_description',
        'price',
        'sale_price',
        'collection',
        'material',
        'care_instructions',
        'model_3d',
        'is_featured',
        'is_new_arrival',
        'is_active',
        'meta_title',
        'meta_description',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'sale_price' => 'decimal:2',
        'is_featured' => 'boolean',
        'is_new_arrival' => 'boolean',
        'is_active' => 'boolean',
    ];

    // Product category
    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    // Available sizes and colours
    public function variants()
    {
        return $this->hasMany(ProductVariant::class);
    }

    // All product images
    public function images()
    {
        return $this->hasMany(ProductImage::class)
            ->orderBy('sort_order');
    }

    // Main product image
    public function primaryImage()
    {
        return $this->hasOne(ProductImage::class)
            ->where('is_primary', true);
    }

    // Current selling price
    public function getCurrentPriceAttribute()
    {
        return $this->is_on_sale
            ? $this->sale_price
            : $this->price;
    }

    // Check whether product is discounted
    public function getIsOnSaleAttribute()
    {
        return $this->sale_price !== null
            && $this->sale_price >= 0
            && $this->sale_price < $this->price;
    }

    // Calculate discount percentage
    public function getDiscountPercentageAttribute()
    {
        if (!$this->is_on_sale || $this->price <= 0) {
            return 0;
        }

        return (int) round(
            (($this->price - $this->sale_price)
                / $this->price) * 100
        );
    }

    // Total available stock
 public function getTotalStockAttribute(): int
{
    return (int) $this->variants()
        ->where('is_active', true)
        ->sum('stock');
}

public function getTotalAvailableStockAttribute(): int
{
    return (int) $this->variants()
        ->where('is_active', true)
        ->selectRaw(
            'COALESCE(SUM(GREATEST(stock - reserved_stock, 0)), 0) as available'
        )
        ->first()
        ->available;
}

public function getTotalReservedStockAttribute(): int
{
    return (int) $this->variants()
        ->where('is_active', true)
        ->sum('reserved_stock');
}

    // Check product availability
 public function getInStockAttribute(): bool
{
    return $this->is_active
        && $this->total_available_stock > 0;
}

    // Active products
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    // Featured products
    public function scopeFeatured($query)
    {
        return $query->where('is_featured', true);
    }

    // New arrivals
    public function scopeNewArrivals($query)
    {
        return $query->where('is_new_arrival', true);
    }

    // SEO-friendly route URLs
    public function getRouteKeyName()
    {
        return 'slug';
    }

    public function wishlists():
    \Illuminate\Database\Eloquent\Relations\HasMany
{
    return $this->hasMany(Wishlist::class);
}

public function orderItems(): \Illuminate\Database\Eloquent\Relations\HasMany
{
    return $this->hasMany(
        \App\Models\OrderItem::class
    );
}
}