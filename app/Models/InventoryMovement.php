<?php

namespace App\Models;

use App\Enums\InventoryMovementType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class InventoryMovement extends Model
{
    use HasFactory;

    public $timestamps = false;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [

            'type' => InventoryMovementType::class,

            'stock_change' => 'integer',

            'reserved_change' => 'integer',

            'stock_before' => 'integer',

            'stock_after' => 'integer',

            'reserved_before' => 'integer',

            'reserved_after' => 'integer',

            'metadata' => 'array',

            'created_at' => 'datetime',

        ];
    }

    protected static function booted(): void
    {
        static::updating(function () {

            throw new LogicException(
                'Inventory movement records cannot be modified.'
            );

        });

        static::deleting(function () {

            throw new LogicException(
                'Inventory movement records cannot be deleted.'
            );

        });
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(
            ProductVariant::class,
            'product_variant_id'
        );
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }

    public function reservation(): BelongsTo
    {
        return $this->belongsTo(
            InventoryReservation::class,
            'inventory_reservation_id'
        );
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'performed_by'
        );
    }

    public function getAvailableBeforeAttribute(): int
    {
        return $this->stock_before
            - $this->reserved_before;
    }

    public function getAvailableAfterAttribute(): int
    {
        return $this->stock_after
            - $this->reserved_after;
    }
}