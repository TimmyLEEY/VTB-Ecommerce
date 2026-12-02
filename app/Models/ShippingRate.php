<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShippingRate extends Model
{
    use HasFactory;

    protected $fillable = [

        'shipping_zone_id',

        'name',

        'code',

        'description',

        'currency',

        'amount_minor',

        'delivery_days_min',

        'delivery_days_max',

        'minimum_order_minor',

        'maximum_order_minor',

        'sort_order',

        'is_active',

    ];

    protected function casts(): array
    {
        return [

            'amount_minor' => 'integer',

            'delivery_days_min' => 'integer',

            'delivery_days_max' => 'integer',

            'minimum_order_minor' => 'integer',

            'maximum_order_minor' => 'integer',

            'sort_order' => 'integer',

            'is_active' => 'boolean',

        ];
    }

    public function shippingZone(): BelongsTo
    {
        return $this->belongsTo(
            ShippingZone::class
        );
    }

    public function scopeActive(
        Builder $query
    ): Builder {

        return $query->where('is_active', true);

    }

    public function getAmountFormattedAttribute(): string
    {
        $symbol = $this->currency === 'NGN'
            ? '₦'
            : $this->currency . ' ';

        $whole = intdiv($this->amount_minor, 100);

        $fraction = str_pad(
            (string) ($this->amount_minor % 100),
            2,
            '0',
            STR_PAD_LEFT
        );

        return $symbol
            . number_format($whole)
            . '.'
            . $fraction;
    }

    public function getDeliveryEstimateAttribute(): ?string
    {
        if (
            $this->delivery_days_min === null ||
            $this->delivery_days_max === null
        ) {
            return null;
        }

        if (
            $this->delivery_days_min ===
            $this->delivery_days_max
        ) {

            return $this->delivery_days_min
                . (
                    $this->delivery_days_min === 1
                        ? ' business day'
                        : ' business days'
                );

        }

        return $this->delivery_days_min
            . '–'
            . $this->delivery_days_max
            . ' business days';
    }
}