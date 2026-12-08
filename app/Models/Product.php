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
        'collection_id',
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

    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    public function collectionRecord()
    {
        return $this->belongsTo(
            Collection::class,
            'collection_id'
        );
    }

    public function variants()
    {
        return $this->hasMany(ProductVariant::class);
    }

    public function images()
    {
        return $this->hasMany(ProductImage::class)
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    public function primaryImage()
    {
        return $this->hasOne(ProductImage::class)
            ->where('is_primary', true);
    }

    public function getCurrentPriceAttribute()
    {
        return $this->is_on_sale
            ? $this->sale_price
            : $this->price;
    }

    public function getIsOnSaleAttribute()
    {
        return $this->sale_price !== null
            && $this->sale_price >= 0
            && $this->sale_price < $this->price;
    }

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
                'COALESCE(SUM(
                    CASE
                        WHEN stock > reserved_stock
                        THEN stock - reserved_stock
                        ELSE 0
                    END
                ), 0) as available'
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

    public function getInStockAttribute(): bool
    {
        return $this->is_active
            && $this->total_available_stock > 0;
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeFeatured($query)
    {
        return $query->where('is_featured', true);
    }

    public function scopeNewArrivals($query)
    {
        return $query->where('is_new_arrival', true);
    }

    public function getRouteKeyName()
    {
        return 'slug';
    }

    public function wishlists():
        \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Wishlist::class);
    }

    public function orderItems():
        \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(OrderItem::class);
    }
}