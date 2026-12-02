<?php

namespace App\Models;

use App\Enums\InventoryReservationStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InventoryReservation extends Model
{
    use HasFactory;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [

            'status' => InventoryReservationStatus::class,

            'quantity' => 'integer',

            'reserved_at' => 'datetime',

            'expires_at' => 'datetime',

            'consumed_at' => 'datetime',

            'released_at' => 'datetime',

        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function orderItem(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class);
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(
            ProductVariant::class,
            'product_variant_id'
        );
    }

    public function scopeActive(
        Builder $query
    ): Builder {

        return $query->where(
            'status',
            InventoryReservationStatus::Active->value
        );
    }

    public function scopeDueForReconciliation(
        Builder $query
    ): Builder {

        return $query
            ->active()
            ->where('expires_at', '<=', now());
    }

    public function isActive(): bool
    {
        return $this->status ===
            InventoryReservationStatus::Active;
    }

    public function isConsumed(): bool
    {
        return $this->status ===
            InventoryReservationStatus::Consumed;
    }

    public function isPastExpiry(): bool
    {
        return $this->expires_at !== null

            && $this->expires_at->isPast();
    }

    public function requiresReconciliation(): bool
    {
        return $this->isActive()

            && $this->isPastExpiry();
    }

    public function getRemainingSecondsAttribute(): int
    {
        if (
            !$this->isActive() ||
            !$this->expires_at
        ) {

            return 0;

        }

        return max(

            0,

            $this->expires_at->timestamp
                - now()->timestamp

        );
    }
}