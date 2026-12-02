<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class OrderItem extends Model
{
    use HasFactory;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [

            'quantity' => 'integer',

            'unit_price_minor' => 'integer',

            'original_unit_price_minor' => 'integer',

            'subtotal_minor' => 'integer',

            'discount_minor' => 'integer',

            'total_minor' => 'integer',

            'refunded_quantity' => 'integer',

            'refunded_minor' => 'integer',

        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)
            ->withTrashed();
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(
            ProductVariant::class,
            'product_variant_id'
        );
    }

    public function getImageUrlAttribute(): ?string
    {
        $path = $this->image_path;

        if (!$path) {

            return null;

        }

        if (str_starts_with($path, 'https://')) {

            return $path;

        }

        if (str_starts_with($path, 'images/')) {

            return asset($path);

        }

        if (
            str_contains($path, '..') ||
            str_contains($path, '\\') ||
            str_contains($path, ':') ||
            str_starts_with($path, '/')
        ) {

            return null;

        }

        return Storage::disk('public')->url($path);
    }

    public function getVariantDescriptionAttribute(): string
    {
        return collect([

            $this->color,

            $this->size,

        ])->filter()
            ->implode(' / ');
    }

    public function getUnitPriceFormattedAttribute(): string
    {
        return $this->order->formatMoney(
            $this->unit_price_minor
        );
    }

    public function getSubtotalFormattedAttribute(): string
    {
        return $this->order->formatMoney(
            $this->subtotal_minor
        );
    }

    public function getTotalFormattedAttribute(): string
    {
        return $this->order->formatMoney(
            $this->total_minor
        );
    }

    public function getRemainingQuantityAttribute(): int
    {
        return max(

            0,

            $this->quantity - $this->refunded_quantity

        );
    }


    public function inventoryReservation(): \Illuminate\Database\Eloquent\Relations\HasOne
{
    return $this->hasOne(
        \App\Models\InventoryReservation::class
    );
}

public function inventoryMovements(): \Illuminate\Database\Eloquent\Relations\HasMany
{
    return $this->hasMany(
        \App\Models\InventoryMovement::class
    );
}
}