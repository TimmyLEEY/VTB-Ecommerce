<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;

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

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    // Variant-specific price or default product price
    public function getCurrentPriceAttribute()
    {
        return $this->price
            ?? $this->product->current_price;
    }

    // Check availability
  public function getInStockAttribute(): bool
{
    return $this->is_active

        && $this->available_stock > 0;
}

    // Low stock notification
  public function getIsLowStockAttribute(): bool
{
    return $this->available_stock > 0

        && $this->available_stock
            <= $this->low_stock_threshold;
}

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

   public function scopeAvailable(
    \Illuminate\Database\Eloquent\Builder $query
): \Illuminate\Database\Eloquent\Builder {

    return $query

        ->where('is_active', true)

        ->whereColumn(
            'stock',
            '>',
            'reserved_stock'
        );
}

    public function orderItems(): \Illuminate\Database\Eloquent\Relations\HasMany
{
    return $this->hasMany(
        \App\Models\OrderItem::class,
        'product_variant_id'
    );
}

public function inventoryReservations(): \Illuminate\Database\Eloquent\Relations\HasMany
{
    return $this->hasMany(
        \App\Models\InventoryReservation::class,
        'product_variant_id'
    );
}

public function inventoryMovements(): \Illuminate\Database\Eloquent\Relations\HasMany
{
    return $this->hasMany(
        \App\Models\InventoryMovement::class,
        'product_variant_id'
    );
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
}