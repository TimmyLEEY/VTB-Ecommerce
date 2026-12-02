<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Builder;

class Address extends Model
{
    use HasFactory;

    protected $fillable = [
        'label',
        'recipient_name',
        'phone',
        'country_code',
        'state',
        'city',
        'address_line_1',
        'address_line_2',
        'postal_code',
        'landmark',
    ];

    protected $hidden = [
        'default_owner_id',
    ];

    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function scopeDefault(
        Builder $query
    ): Builder {

        return $query->where(
            'is_default',
            true
        );
    }
}