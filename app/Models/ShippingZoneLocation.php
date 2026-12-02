<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ShippingZoneLocation extends Model
{
    use HasFactory;

    protected $fillable = [

        'shipping_zone_id',

        'country_code',

        'state',

        'city',

        'is_active',

    ];

    protected function casts(): array
    {
        return [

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
}