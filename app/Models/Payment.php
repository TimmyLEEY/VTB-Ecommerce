<?php

namespace App\Models;

use App\Enums\PaymentTransactionStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Payment extends Model
{
    use HasFactory;

    /*
    |--------------------------------------------------------------------------
    | Mass assignment protection
    |--------------------------------------------------------------------------
    */

    protected $guarded = ['*'];

    /*
    |--------------------------------------------------------------------------
    | Hidden attributes
    |--------------------------------------------------------------------------
    */

    protected $hidden = [
        'authorization_url',
        'access_code',
        'transfer_account_number',
        'gateway_response',
        'metadata',
        'last_verification_error',
        'review_reason',
        'failure_reason',
    ];

    /*
    |--------------------------------------------------------------------------
    | Attribute casting
    |--------------------------------------------------------------------------
    */

    protected function casts(): array
    {
        return [
            'status' => PaymentTransactionStatus::class,

            'attempt_number' => 'integer',

            'amount_minor' => 'integer',
            'paid_minor' => 'integer',
            'fee_minor' => 'integer',
            'refunded_minor' => 'integer',

            'requires_review' => 'boolean',

            'authorization_url' => 'encrypted',
            'access_code' => 'encrypted',
            'transfer_account_number' => 'encrypted',

            'initialization_started_at' => 'datetime',
            'initialized_at' => 'datetime',
            'expires_at' => 'datetime',
            'transfer_expires_at' => 'datetime',

            'paid_at' => 'datetime',
            'verified_at' => 'datetime',
            'applied_at' => 'datetime',
            'failed_at' => 'datetime',
            'cancelled_at' => 'datetime',

            'verification_attempts' => 'integer',

            'last_verification_at' => 'datetime',
            'next_verification_at' => 'datetime',

            'metadata' => 'array',
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Route model binding
    |--------------------------------------------------------------------------
    */

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    /*
    |--------------------------------------------------------------------------
    | Relationships
    |--------------------------------------------------------------------------
    */

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(PaymentEvent::class)
            ->orderBy('created_at')
            ->orderBy('id');
    }

    public function webhooks(): HasMany
    {
        return $this->hasMany(PaymentWebhook::class);
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class);
    }

    public function customerTimeline(): HasMany
    {
        return $this->hasMany(PaymentEvent::class)
            ->where('is_customer_visible', true)
            ->orderBy('created_at')
            ->orderBy('id');
    }

    /*
    |--------------------------------------------------------------------------
    | Query scopes
    |--------------------------------------------------------------------------
    */

    public function scopeForCustomer(
        Builder $query,
        int $userId
    ): Builder {
        return $query->where('user_id', $userId);
    }

    public function scopeForOrder(
        Builder $query,
        int $orderId
    ): Builder {
        return $query->where('order_id', $orderId);
    }

    public function scopeForMerchant(
        Builder $query,
        string $provider,
        string $environment,
        string $merchantAccount
    ): Builder {
        return $query
            ->where('provider', $provider)
            ->where('environment', $environment)
            ->where('merchant_account', $merchantAccount);
    }

    public function scopeSuccessful(
        Builder $query
    ): Builder {
        return $query
            ->where(
                'status',
                PaymentTransactionStatus::Successful->value
            )
            ->whereNotNull('verified_at')
            ->whereColumn('paid_minor', 'amount_minor')
            ->where('amount_minor', '>', 0);
    }

    public function scopeApplied(
        Builder $query
    ): Builder {
        return $query->whereNotNull('applied_at');
    }

    public function scopeInProgress(
        Builder $query
    ): Builder {
        return $query->whereIn('status', [
            PaymentTransactionStatus::Created->value,
            PaymentTransactionStatus::Initializing->value,
            PaymentTransactionStatus::InitializationUnknown->value,
            PaymentTransactionStatus::AwaitingPayment->value,
            PaymentTransactionStatus::Pending->value,
            PaymentTransactionStatus::Processing->value,
        ]);
    }

    public function scopeRequiresReview(
        Builder $query
    ): Builder {
        return $query->where(function (Builder $query) {
            $query
                ->where('requires_review', true)
                ->orWhereIn('status', [
                    PaymentTransactionStatus::InitializationUnknown->value,
                    PaymentTransactionStatus::Disputed->value,
                    PaymentTransactionStatus::ReviewRequired->value,
                ]);
        });
    }

    public function scopeDueForReconciliation(
        Builder $query
    ): Builder {
        return $query
            ->whereNotNull('next_verification_at')
            ->where('next_verification_at', '<=', now());
    }

    public function scopeBankTransfer(
        Builder $query
    ): Builder {
        return $query->where(function (Builder $query) {
            $query
                ->where('channel', 'bank_transfer')
                ->orWhere(function (Builder $query) {
                    $query
                        ->whereNull('channel')
                        ->where(
                            'requested_channel',
                            'bank_transfer'
                        );
                });
        });
    }

    public function scopeCard(
        Builder $query
    ): Builder {
        return $query->where(function (Builder $query) {
            $query
                ->where('channel', 'card')
                ->orWhere(function (Builder $query) {
                    $query
                        ->whereNull('channel')
                        ->where('requested_channel', 'card');
                });
        });
    }

    /*
    |--------------------------------------------------------------------------
    | Payment state helpers
    |--------------------------------------------------------------------------
    */

    public function isSuccessful(): bool
    {
        return $this->status
                === PaymentTransactionStatus::Successful
            && $this->amount_minor > 0
            && $this->paid_minor === $this->amount_minor
            && $this->verified_at !== null;
    }

    public function isVerified(): bool
    {
        return $this->verified_at !== null;
    }

    public function isApplied(): bool
    {
        return $this->applied_at !== null;
    }

    public function isInProgress(): bool
    {
        return $this->status?->isInProgress() ?? false;
    }

    public function isUnderReview(): bool
    {
        return $this->requires_review
            || ($this->status?->isUnderReview() ?? false);
    }

    public function isPastExpiry(): bool
    {
        return $this->expires_at !== null
            && $this->expires_at->lte(now());
    }

    public function isTransferAccountExpired(): bool
    {
        return $this->transfer_expires_at !== null
            && $this->transfer_expires_at->lte(now());
    }

    public function isBankTransfer(): bool
    {
        return ($this->channel ?? $this->requested_channel)
            === 'bank_transfer';
    }

    public function isCard(): bool
    {
        return ($this->channel ?? $this->requested_channel)
            === 'card';
    }

    public function hasTransferAccount(): bool
    {
        return filled($this->transfer_bank_name)
            && filled($this->transfer_account_number)
            && filled($this->transfer_account_name);
    }

    public function canDisplayTransferAccount(): bool
    {
        return $this->isBankTransfer()
            && $this->hasTransferAccount()
            && $this->status
                === PaymentTransactionStatus::AwaitingPayment
            && !$this->isUnderReview()
            && !$this->isPastExpiry()
            && $this->transfer_expires_at !== null
            && !$this->isTransferAccountExpired()
            && $this->paid_minor === 0
            && !$this->isApplied();
    }

    public function hasHostedCheckout(): bool
    {
        return filled($this->authorization_url)
            && filled($this->access_code);
    }

    public function isFullyRefunded(): bool
    {
        return $this->paid_minor > 0
            && $this->refunded_minor === $this->paid_minor;
    }

    public function isPartiallyRefunded(): bool
    {
        return $this->refunded_minor > 0
            && $this->refunded_minor < $this->paid_minor;
    }

    /*
    |--------------------------------------------------------------------------
    | Financial calculations
    |--------------------------------------------------------------------------
    */

    public function getNetPaidMinorAttribute(): int
    {
        return max(
            0,
            (int) $this->paid_minor
                - (int) $this->refunded_minor
        );
    }

    public function getOutstandingMinorAttribute(): int
    {
        return max(
            0,
            (int) $this->amount_minor
                - (int) $this->paid_minor
        );
    }

    public function getUnrefundedMinorAttribute(): int
    {
        return max(
            0,
            (int) $this->paid_minor
                - (int) $this->refunded_minor
        );
    }

    public function getOverpaymentMinorAttribute(): int
    {
        return max(
            0,
            (int) $this->paid_minor
                - (int) $this->amount_minor
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Formatted financial attributes
    |--------------------------------------------------------------------------
    */

    public function getAmountFormattedAttribute(): string
    {
        return $this->formatMoney(
            (int) $this->amount_minor
        );
    }

    public function getPaidFormattedAttribute(): string
    {
        return $this->formatMoney(
            (int) $this->paid_minor
        );
    }

    public function getFeeFormattedAttribute(): ?string
    {
        if ($this->fee_minor === null) {
            return null;
        }

        return $this->formatMoney(
            (int) $this->fee_minor
        );
    }

    public function getRefundedFormattedAttribute(): string
    {
        return $this->formatMoney(
            (int) $this->refunded_minor
        );
    }

    public function getNetPaidFormattedAttribute(): string
    {
        return $this->formatMoney(
            $this->net_paid_minor
        );
    }

    public function getOutstandingFormattedAttribute(): string
    {
        return $this->formatMoney(
            $this->outstanding_minor
        );
    }

    public function getUnrefundedFormattedAttribute(): string
    {
        return $this->formatMoney(
            $this->unrefunded_minor
        );
    }

    public function getOverpaymentFormattedAttribute(): string
    {
        return $this->formatMoney(
            $this->overpayment_minor
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Display attributes
    |--------------------------------------------------------------------------
    */

    public function getStatusLabelAttribute(): string
    {
        return $this->status?->label() ?? 'Unknown';
    }

    public function getStatusColorAttribute(): string
    {
        return $this->status?->color() ?? 'gray';
    }

    public function getChannelLabelAttribute(): string
    {
        return match (
            $this->channel ?? $this->requested_channel
        ) {
            'card' => 'Debit / Credit Card',
            'bank_transfer' => 'Bank Transfer',
            'bank' => 'Bank Payment',
            'ussd' => 'USSD',
            'mobile_money' => 'Mobile Money',
            'qr' => 'QR Payment',
            'eft' => 'Electronic Funds Transfer',
            default => 'Not Selected',
        };
    }

    public function getProviderLabelAttribute(): string
    {
        return match ($this->provider) {
            'paystack' => 'Paystack',
            default => ucfirst(
                (string) $this->provider
            ),
        };
    }

    public function getMaskedTransferAccountNumberAttribute(): ?string
    {
        $accountNumber = $this->transfer_account_number;

        if (blank($accountNumber)) {
            return null;
        }

        $length = strlen($accountNumber);

        if ($length <= 4) {
            return str_repeat('*', $length);
        }

        return str_repeat('*', $length - 4)
            . substr($accountNumber, -4);
    }

    /*
    |--------------------------------------------------------------------------
    | Expiry countdown
    |--------------------------------------------------------------------------
    */

    public function getRemainingSecondsAttribute(): int
    {
        if ($this->expires_at === null) {
            return 0;
        }

        return max(
            0,
            $this->expires_at->getTimestamp()
                - now()->getTimestamp()
        );
    }

    public function getTransferRemainingSecondsAttribute(): int
    {
        if ($this->transfer_expires_at === null) {
            return 0;
        }

        return max(
            0,
            $this->transfer_expires_at->getTimestamp()
                - now()->getTimestamp()
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Money formatting
    |--------------------------------------------------------------------------
    */

    private function formatMoney(int $amountMinor): string
    {
        if ($amountMinor < 0) {
            throw new \LogicException(
                'Payment amounts cannot be negative.'
            );
        }

        $whole = intdiv($amountMinor, 100);

        $fraction = str_pad(
            (string) ($amountMinor % 100),
            2,
            '0',
            STR_PAD_LEFT
        );

        $formatted = preg_replace(
            '/\B(?=(\d{3})+(?!\d))/',
            ',',
            (string) $whole
        );

        $symbol = match ($this->currency) {
            'NGN' => '₦',
            'USD' => '$',
            'GBP' => '£',
            'EUR' => '€',
            default => $this->currency . ' ',
        };

        return $symbol
            . $formatted
            . '.'
            . $fraction;
    }
}