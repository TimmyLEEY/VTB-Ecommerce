<?php

namespace App\Models;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Database\Eloquent\Relations\HasMany;
use App\Notifications\VerifyEmailNotification;
use App\Notifications\ResetPasswordNotification;


class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /*
    |--------------------------------------------------------------------------
    | Account Roles
    |--------------------------------------------------------------------------
    */

    public const ROLE_CUSTOMER = 'customer';

    public const ROLE_ADMIN = 'admin';

    public const ADMIN_OWNER = 'owner';

public const ADMIN_MANAGER = 'admin';

public const ADMIN_STAFF = 'staff';

    /*
    |--------------------------------------------------------------------------
    | Mass Assignable Attributes
    |--------------------------------------------------------------------------
    */

    protected $fillable = [
        'name',
        'email',
        'password',
        'phone',
    ];

    /*
    |--------------------------------------------------------------------------
    | Hidden Attributes
    |--------------------------------------------------------------------------
    */

    protected $hidden = [
        'password',
        'remember_token',
        'google_id',
    ];

    /*
    |--------------------------------------------------------------------------
    | Attribute Casting
    |--------------------------------------------------------------------------
    */

   protected function casts(): array
{
    return [

        'email_verified_at' => 'datetime',

        'password' => 'hashed',

        'is_active' => 'boolean',

        'last_login_at' => 'datetime',

        'security_version' => 'integer',

        'password_changed_at' => 'datetime',

        'admin_permissions' => 'array',

    ];
}

    /*
    |--------------------------------------------------------------------------
    | Customer Shopping Bag
    |--------------------------------------------------------------------------
    */

    public function cart(): HasOne
    {
        return $this->hasOne(Cart::class);
    }

    /*
    |--------------------------------------------------------------------------
    | Account Permissions
    |--------------------------------------------------------------------------
    */

    public function isAdmin(): bool
    {
        return $this->role === self::ROLE_ADMIN;
    }

    public function isCustomer(): bool
    {
        return $this->role === self::ROLE_CUSTOMER;
    }

    public function isActive(): bool
    {
        return $this->is_active === true;
    }

    /*
    |--------------------------------------------------------------------------
    | Authentication Methods
    |--------------------------------------------------------------------------
    */

    public function hasGoogleAccount(): bool
    {
        return !empty($this->google_id);
    }

    public function hasPassword(): bool
    {
        return !empty($this->password);
    }


    public function addresses(): HasMany
    {
        return $this->hasMany(Address::class);
    }

    public function defaultAddress(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(Address::class)
            ->where('is_default', true);
    }

    /**
     * Send the branded VTB email verification notification.
     */
    public function sendEmailVerificationNotification()
    {
        $this->notify(new VerifyEmailNotification());
    }


    /**
     * Send the branded VTB password reset notification.
     */
    public function sendPasswordResetNotification($token)
    {
        $this->notify(new ResetPasswordNotification($token));
    }

    public function securityEvents(): \Illuminate\Database\Eloquent\Relations\HasMany
{
    return $this->hasMany(AccountSecurityEvent::class);
}
public function wishlists(): HasMany
{
    return $this->hasMany(Wishlist::class);
}
public function wishlistProducts():
    \Illuminate\Database\Eloquent\Relations\BelongsToMany
{
    return $this->belongsToMany(

        Product::class,

        'wishlists',

        'user_id',

        'product_id'

    )->withTimestamps();
}

public function orders(): \Illuminate\Database\Eloquent\Relations\HasMany
{
    return $this->hasMany(
        \App\Models\Order::class
    );
}

public function payments(): HasMany
{
    return $this->hasMany(Payment::class)
        ->orderByDesc('created_at')
        ->orderByDesc('id');
}

public function refunds(): HasMany
{
    return $this->hasMany(Refund::class)
        ->orderByDesc('created_at')
        ->orderByDesc('id');
}

public function paymentEventsPerformed(): HasMany
{
    return $this->hasMany(
        PaymentEvent::class,
        'performed_by'
    );
}

public function requestedRefunds(): HasMany
{
    return $this->hasMany(
        Refund::class,
        'requested_by'
    );
}

public function approvedRefunds(): HasMany
{
    return $this->hasMany(
        Refund::class,
        'approved_by'
    );
}

public function rejectedRefunds(): HasMany
{
    return $this->hasMany(
        Refund::class,
        'rejected_by'
    );
}

public function isOwner(): bool
{
    return $this->isAdmin()
        && $this->admin_role === self::ADMIN_OWNER;
}

public function isManager(): bool
{
    return $this->isAdmin()
        && $this->admin_role === self::ADMIN_MANAGER;
}

public function isStaff(): bool
{
    return $this->isAdmin()
        && $this->admin_role === self::ADMIN_STAFF;
}


public function hasAdminPermission(
    string $permission
): bool {

    if (
        !$this->isAdmin()
        || !$this->isActive()
        || !$this->hasVerifiedEmail()
    ) {
        return false;
    }

    if (!array_key_exists(
        $permission,
        config('admin.permissions', [])
    )) {
        return false;
    }

    if ($this->isOwner()) {
        return true;
    }

    if (!$this->isManager() && !$this->isStaff()) {
        return false;
    }

    return in_array(
        $permission,
        $this->admin_permissions ?? [],
        true
    );
}
}
