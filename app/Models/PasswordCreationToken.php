<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PasswordCreationToken extends Model
{
    protected $fillable = [

        'user_id',

        'token_hash',

        'session_hash',

        'security_version',

        'expires_at',

    ];

    protected $hidden = [

        'token_hash',

        'session_hash',

    ];

    protected function casts(): array
    {
        return [

            'expires_at' => 'datetime',

            'security_version' => 'integer',

        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function hasExpired(): bool
    {
        return $this->expires_at->lessThanOrEqualTo(now());
    }
}