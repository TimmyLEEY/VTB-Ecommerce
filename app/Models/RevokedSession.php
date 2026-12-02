<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RevokedSession extends Model
{
    protected $fillable = [

        'user_id',

        'session_hash',

        'revoked_at',

        'expires_at',

    ];

    protected $hidden = [

        'session_hash',

    ];

    protected function casts(): array
    {
        return [

            'revoked_at' => 'datetime',

            'expires_at' => 'datetime',

        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}