<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;
use LogicException;

class OrderStatusHistory extends Model
{
    use HasFactory;

    public $timestamps = false;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [

            'metadata' => 'array',

            'is_customer_visible' => 'boolean',

            'created_at' => 'datetime',

        ];
    }

    protected static function booted(): void
    {
        static::updating(function () {

            throw new LogicException(
                'Order history records cannot be modified.'
            );

        });

        static::deleting(function () {

            throw new LogicException(
                'Order history records cannot be deleted.'
            );

        });
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'changed_by'
        );
    }

    public function getPreviousStatusLabelAttribute(): ?string
    {
        if (!$this->previous_status) {

            return null;

        }

        return Str::headline(
            $this->previous_status
        );
    }

    public function getNewStatusLabelAttribute(): string
    {
        return Str::headline(
            $this->new_status
        );
    }
}