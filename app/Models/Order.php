<?php

namespace App\Models;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\FulfillmentStatus;
use App\Enums\ShippingMode;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Order extends Model
{
    use HasFactory;

    protected $guarded = ['*'];

    protected $hidden = [

        'checkout_token',
        'checkout_fingerprint',
        'cart_snapshot',
        'cart_cleaned_at',
        'confirmation_email_claimed_at',
        'confirmation_email_next_attempt_at',
        'confirmation_email_attempts',
        'confirmation_email_error',

    ];

    protected function casts(): array
    {
        return [

            'status' => OrderStatus::class,
            'payment_status' => PaymentStatus::class,
            'fulfillment_status' => FulfillmentStatus::class,
            'shipping_mode' => ShippingMode::class,

            'subtotal_minor' => 'integer',
            'discount_minor' => 'integer',
            'shipping_fee_minor' => 'integer',
            'tax_minor' => 'integer',
            'total_minor' => 'integer',
            'paid_minor' => 'integer',
            'refunded_minor' => 'integer',

            'item_count' => 'integer',
            'delivery_days_min' => 'integer',
            'delivery_days_max' => 'integer',

            'expires_at' => 'datetime',
            'paid_at' => 'datetime',
            'confirmed_at' => 'datetime',
            'processing_at' => 'datetime',
            'packed_at' => 'datetime',
            'shipped_at' => 'datetime',
            'delivered_at' => 'datetime',
            'cancelled_at' => 'datetime',

            'cart_snapshot' => 'array',
            'cart_cleaned_at' => 'datetime',

            'confirmation_email_sent_at' => 'datetime',
            'confirmation_email_claimed_at' => 'datetime',
            'confirmation_email_next_attempt_at' => 'datetime',
            'confirmation_email_attempts' => 'integer',

        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Relationships
    |--------------------------------------------------------------------------
    */

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function addresses(): HasMany
    {
        return $this->hasMany(OrderAddress::class);
    }

    public function shippingAddress(): HasOne
    {
        return $this->hasOne(OrderAddress::class)
            ->where('type', 'shipping');
    }

    public function billingAddress(): HasOne
    {
        return $this->hasOne(OrderAddress::class)
            ->where('type', 'billing');
    }

    public function shippingZone(): BelongsTo
    {
        return $this->belongsTo(ShippingZone::class);
    }

    public function shippingRate(): BelongsTo
    {
        return $this->belongsTo(ShippingRate::class);
    }

    public function statusHistories(): HasMany
    {
        return $this->hasMany(OrderStatusHistory::class)
            ->orderBy('created_at')
            ->orderBy('id');
    }

    public function customerTimeline(): HasMany
    {
        return $this->statusHistories()
            ->where('is_customer_visible', true);
    }

    public function inventoryReservations(): HasMany
    {
        return $this->hasMany(
            InventoryReservation::class
        );
    }

    public function inventoryMovements(): HasMany
    {
        return $this->hasMany(
            InventoryMovement::class
        );
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)
            ->orderByDesc('attempt_number');
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class)
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }

    public function latestPayment(): HasOne
    {
        return $this->hasOne(Payment::class)
            ->ofMany('attempt_number', 'max');
    }

    public function appliedPayments(): HasMany
    {
        return $this->hasMany(Payment::class)
            ->whereNotNull('applied_at')
            ->orderBy('applied_at')
            ->orderBy('id');
    }

    /*
    |--------------------------------------------------------------------------
    | Route Binding
    |--------------------------------------------------------------------------
    */

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    /*
    |--------------------------------------------------------------------------
    | Query Scopes
    |--------------------------------------------------------------------------
    */

    public function scopeForCustomer(
        Builder $query,
        int $userId
    ): Builder {

        return $query->where('user_id', $userId);
    }

    public function scopePaid(
        Builder $query
    ): Builder {

        return $query->where(
            'payment_status',
            PaymentStatus::Paid->value
        );
    }

    public function scopeAwaitingPayment(
        Builder $query
    ): Builder {

        return $query->where(
            'status',
            OrderStatus::AwaitingPayment->value
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Financial Helpers
    |--------------------------------------------------------------------------
    */

    public function formatMoney(int $amount): string
    {
        $symbol = $this->currency === 'NGN'
            ? '₦'
            : $this->currency . ' ';

        $whole = intdiv($amount, 100);

        $fraction = str_pad(
            (string) ($amount % 100),
            2,
            '0',
            STR_PAD_LEFT
        );

        return $symbol
            . number_format($whole)
            . '.'
            . $fraction;
    }

    public function getSubtotalFormattedAttribute(): string
    {
        return $this->formatMoney(
            $this->subtotal_minor
        );
    }

    public function getDiscountFormattedAttribute(): string
    {
        return $this->formatMoney(
            $this->discount_minor
        );
    }

    public function getShippingFeeFormattedAttribute(): string
    {
        if ($this->shipping_mode === ShippingMode::Manual) {

            return 'Arranged separately';
        }

        return $this->formatMoney(
            $this->shipping_fee_minor
        );
    }

    public function getTotalFormattedAttribute(): string
    {
        return $this->formatMoney(
            $this->total_minor
        );
    }

    public function getPaidFormattedAttribute(): string
    {
        return $this->formatMoney(
            $this->paid_minor
        );
    }

    public function getRefundedFormattedAttribute(): string
    {
        return $this->formatMoney(
            $this->refunded_minor
        );
    }

    public function getNetPaidMinorAttribute(): int
    {
        return max(
            0,
            $this->paid_minor - $this->refunded_minor
        );
    }

    public function getOutstandingMinorAttribute(): int
    {
        return max(
            0,
            $this->total_minor - $this->paid_minor
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Order State Helpers
    |--------------------------------------------------------------------------
    */

    public function isPaid(): bool
    {
        return $this->payment_status === PaymentStatus::Paid

            && $this->paid_minor === $this->total_minor

            && $this->refunded_minor === 0;
    }

    public function isExpired(): bool
    {
        return $this->status === OrderStatus::Expired

            || (
                $this->status === OrderStatus::AwaitingPayment

                && $this->expires_at !== null

                && $this->expires_at->lte(now())
            );
    }

    public function isCancelled(): bool
    {
        return $this->status === OrderStatus::Cancelled;
    }

    public function isDelivered(): bool
    {
        return $this->fulfillment_status
            === FulfillmentStatus::Delivered;
    }

    public function usesManualDelivery(): bool
    {
        return $this->shipping_mode === ShippingMode::Manual;
    }

    public function canAttemptPayment(): bool
    {
        return $this->status === OrderStatus::AwaitingPayment

            && in_array(
                $this->payment_status,
                [
                    PaymentStatus::Unpaid,
                    PaymentStatus::Failed,
                ],
                true
            )

            && $this->paid_minor === 0

            && $this->total_minor > 0

            && $this->expires_at !== null

            && !$this->isExpired();
    }

    /*
    |--------------------------------------------------------------------------
    | Post-Payment Helpers
    |--------------------------------------------------------------------------
    */

    public function hasCartSnapshot(): bool
    {
        return is_array($this->cart_snapshot)

            && !empty($this->cart_snapshot['cart_id'])

            && !empty($this->cart_snapshot['items']);
    }

    public function isCartCleaned(): bool
    {
        return $this->cart_cleaned_at !== null;
    }

    public function hasConfirmationEmailBeenSent(): bool
    {
        return $this->confirmation_email_sent_at !== null;
    }
}