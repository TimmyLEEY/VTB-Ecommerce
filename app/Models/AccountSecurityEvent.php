<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AccountSecurityEvent extends Model
{
    public const PASSWORD_CHANGED = 'password_changed';

    public const PASSWORD_CREATED = 'password_created';

    public const PASSWORD_RESET = 'password_reset';

    public const SESSION_REVOKED = 'session_revoked';

    public const OTHER_SESSIONS_REVOKED = 'other_sessions_revoked';

    public const PHONE_VERIFIED = 'phone_verified';

    public const TWO_FACTOR_ENABLED = 'two_factor_enabled';

    public const TWO_FACTOR_DISABLED = 'two_factor_disabled';

    protected $fillable = [
        'event',
        'ip_address',
        'user_agent',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'metadata' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}