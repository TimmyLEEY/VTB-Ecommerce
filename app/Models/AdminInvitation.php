<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AdminInvitation extends Model
{
    protected $guarded = ['*'];

    protected $hidden = [
        'token_hash',
    ];

    protected function casts(): array
    {
        return [
            'permissions' => 'array',
            'expires_at' => 'datetime',
            'accepted_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function inviter(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'invited_by'
        );
    }

    public function isPending(): bool
    {
        return $this->accepted_at === null
            && $this->cancelled_at === null
            && $this->expires_at->isFuture();
    }

    public function getStatusAttribute(): string
    {
        if ($this->accepted_at) {
            return 'Accepted';
        }

        if ($this->cancelled_at) {
            return 'Cancelled';
        }

        if ($this->expires_at->isPast()) {
            return 'Expired';
        }

        return 'Pending';
    }
}