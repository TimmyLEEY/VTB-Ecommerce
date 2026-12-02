<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderAddress extends Model
{
    use HasFactory;

    protected $guarded = ['*'];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function getFormattedAddressAttribute(): string
    {
        return collect([

            $this->address_line_1,

            $this->address_line_2,

            $this->city,

            $this->state,

            $this->postal_code,

            $this->country_name ?: $this->country_code,

        ])->filter()
            ->implode(', ');
    }

    public function getAddressLinesAttribute(): array
    {
        return collect([

            $this->recipient_name,

            $this->address_line_1,

            $this->address_line_2,

            collect([

                $this->city,

                $this->state,

                $this->postal_code,

            ])->filter()->implode(', '),

            $this->country_name ?: $this->country_code,

            $this->phone,

        ])->filter()
            ->values()
            ->all();
    }

    public function isShipping(): bool
    {
        return $this->type === 'shipping';
    }

    public function isBilling(): bool
    {
        return $this->type === 'billing';
    }
}