<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ShippingZone extends Model
{
    use HasFactory;

    protected $fillable = [

        'name',

        'slug',

        'description',

        'priority',

        'is_active',

    ];

    protected function casts(): array
    {
        return [

            'priority' => 'integer',

            'is_active' => 'boolean',

        ];
    }

    public function locations(): HasMany
    {
        return $this->hasMany(
            ShippingZoneLocation::class
        );
    }

    public function rates(): HasMany
    {
        return $this->hasMany(
            ShippingRate::class
        );
    }

    public function activeRates(): HasMany
    {
        return $this->rates()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    public function scopeActive(
        Builder $query
    ): Builder {

        return $query->where('is_active', true);

    }
}