<?php

namespace App\Models;

use App\Enums\PaymentWebhookStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class PaymentWebhook extends Model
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
        'idempotency_key',
        'payload',
        'payload_hash',
        'metadata',
        'processing_token',
        'processing_error',
        'review_reason',
        'signing_key_id',
        'signature_timestamp',
    ];

    /*
    |--------------------------------------------------------------------------
    | Default attributes
    |--------------------------------------------------------------------------
    */

    protected $attributes = [
        'provider' => 'paystack',
        'status' => 'received',
        'signature_verified' => false,
        'processing_attempts' => 0,
        'delivery_count' => 1,
        'requires_review' => false,
    ];

    /*
    |--------------------------------------------------------------------------
    | Attribute casting
    |--------------------------------------------------------------------------
    */

    protected function casts(): array
    {
        return [
            'status' => PaymentWebhookStatus::class,

            'signature_verified' => 'boolean',
            'requires_review' => 'boolean',

            'processing_attempts' => 'integer',
            'delivery_count' => 'integer',

            'payload' => 'encrypted:array',
            'metadata' => 'array',

            'signature_timestamp' => 'datetime',

            'processing_started_at' => 'datetime',
            'processing_lease_expires_at' => 'datetime',

            'received_at' => 'datetime',
            'last_received_at' => 'datetime',

            'last_attempt_at' => 'datetime',
            'next_attempt_at' => 'datetime',

            'processed_at' => 'datetime',
            'failed_at' => 'datetime',

            'payload_purged_at' => 'datetime',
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

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    /*
    |--------------------------------------------------------------------------
    | Query scopes
    |--------------------------------------------------------------------------
    */

    public function scopeForPayment(
        Builder $query,
        int $paymentId
    ): Builder {
        return $query->where(
            'payment_id',
            $paymentId
        );
    }

    public function scopeForReference(
        Builder $query,
        string $reference
    ): Builder {
        return $query->where(
            'payment_reference',
            $reference
        );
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

    public function scopeOfType(
        Builder $query,
        string $eventType
    ): Builder {
        return $query->where(
            'event_type',
            $eventType
        );
    }

    public function scopeAuthenticated(
        Builder $query
    ): Builder {
        return $query->where(
            'signature_verified',
            true
        );
    }

    public function scopePending(
        Builder $query
    ): Builder {
        return $query->whereIn('status', [
            PaymentWebhookStatus::Received->value,
            PaymentWebhookStatus::RetryPending->value,
        ]);
    }

    public function scopeProcessed(
        Builder $query
    ): Builder {
        return $query->where(
            'status',
            PaymentWebhookStatus::Processed->value
        );
    }

    public function scopeFailed(
        Builder $query
    ): Builder {
        return $query->where(
            'status',
            PaymentWebhookStatus::Failed->value
        );
    }

    public function scopeRequiresReview(
        Builder $query
    ): Builder {
        return $query->where(function (Builder $query) {
            $query
                ->where('requires_review', true)
                ->orWhereIn('status', [
                    PaymentWebhookStatus::Failed->value,
                    PaymentWebhookStatus::ReviewRequired->value,
                ]);
        });
    }

    public function scopeUnmatched(
        Builder $query
    ): Builder {
        return $query->whereNull('payment_id');
    }

    public function scopeDuplicateDeliveries(
        Builder $query
    ): Builder {
        return $query->where(
            'delivery_count',
            '>',
            1
        );
    }

    /*
    |--------------------------------------------------------------------------
    | Processing scopes
    |--------------------------------------------------------------------------
    */

    public function scopeDueForProcessing(
        Builder $query
    ): Builder {
        $now = now();

        return $query
            ->where('signature_verified', true)
            ->where('requires_review', false)
            ->whereNull('processed_at')
            ->whereNull('payload_purged_at')
            ->whereNotNull('payload')
            ->where(function (Builder $query) use ($now) {

                $query->where(function (
                    Builder $query
                ) use ($now) {

                    $query
                        ->whereIn('status', [
                            PaymentWebhookStatus::Received->value,
                            PaymentWebhookStatus::RetryPending->value,
                        ])
                        ->where(function (
                            Builder $query
                        ) use ($now) {
                            $query
                                ->whereNull('next_attempt_at')
                                ->orWhere(
                                    'next_attempt_at',
                                    '<=',
                                    $now
                                );
                        })
                        ->where(function (
                            Builder $query
                        ) use ($now) {
                            $query
                                ->whereNull(
                                    'processing_lease_expires_at'
                                )
                                ->orWhere(
                                    'processing_lease_expires_at',
                                    '<=',
                                    $now
                                );
                        });

                })->orWhere(function (
                    Builder $query
                ) use ($now) {

                    $query
                        ->where(
                            'status',
                            PaymentWebhookStatus::Processing->value
                        )
                        ->whereNotNull(
                            'processing_lease_expires_at'
                        )
                        ->where(
                            'processing_lease_expires_at',
                            '<=',
                            $now
                        );
                });
            });
    }

    public function scopeExpiredProcessingLeases(
        Builder $query
    ): Builder {
        return $query
            ->where(
                'status',
                PaymentWebhookStatus::Processing->value
            )
            ->whereNotNull(
                'processing_lease_expires_at'
            )
            ->where(
                'processing_lease_expires_at',
                '<=',
                now()
            );
    }

    /*
    |--------------------------------------------------------------------------
    | Webhook state helpers
    |--------------------------------------------------------------------------
    */

    public function isAuthenticated(): bool
    {
        return (bool) $this->signature_verified;
    }

    public function isProcessed(): bool
    {
        return $this->status
                === PaymentWebhookStatus::Processed
            && $this->processed_at !== null;
    }

    public function isProcessing(): bool
    {
        return $this->status
            === PaymentWebhookStatus::Processing;
    }

    public function isPending(): bool
    {
        return $this->status?->isPending() ?? false;
    }

    public function isFailed(): bool
    {
        return $this->status
            === PaymentWebhookStatus::Failed;
    }

    public function isIgnored(): bool
    {
        return $this->status
            === PaymentWebhookStatus::Ignored;
    }

    public function isUnderReview(): bool
    {
        return (bool) $this->requires_review
            || ($this->status?->requiresReview() ?? false);
    }

    public function hasDuplicateDeliveries(): bool
    {
        return $this->delivery_count > 1;
    }

    public function hasMatchedPayment(): bool
    {
        return $this->payment_id !== null;
    }

    public function hasPayload(): bool
    {
        return $this->payload_purged_at === null
            && isset($this->attributes['payload'])
            && $this->attributes['payload'] !== '';
    }

    public function isPayloadPurged(): bool
    {
        return $this->payload_purged_at !== null;
    }

    /*
    |--------------------------------------------------------------------------
    | Processing lease helpers
    |--------------------------------------------------------------------------
    */

    public function hasActiveProcessingLease(): bool
    {
        return $this->processing_lease_expires_at !== null
            && $this->processing_lease_expires_at->gt(now());
    }

    public function hasExpiredProcessingLease(): bool
    {
        return $this->processing_lease_expires_at !== null
            && $this->processing_lease_expires_at->lte(now());
    }

    public function ownsProcessingLease(
        string $token
    ): bool {
        return $this->isProcessing()
            && $this->hasActiveProcessingLease()
            && filled($this->processing_token)
            && filled($token)
            && hash_equals(
                (string) $this->processing_token,
                $token
            );
    }

    public function isRetryDue(): bool
    {
        return $this->next_attempt_at === null
            || $this->next_attempt_at->lte(now());
    }

    public function canBeProcessed(): bool
    {
        if (
            !$this->isAuthenticated()
            || $this->isUnderReview()
            || $this->processed_at !== null
            || !$this->hasPayload()
            || $this->hasActiveProcessingLease()
        ) {
            return false;
        }

        if ($this->isPending()) {
            return $this->isRetryDue();
        }

        return $this->isProcessing()
            && $this->hasExpiredProcessingLease();
    }

    /*
    |--------------------------------------------------------------------------
    | Event type helpers
    |--------------------------------------------------------------------------
    */

    public function isSuccessfulChargeEvent(): bool
    {
        return $this->event_type === 'charge.success';
    }

    public function isRefundEvent(): bool
    {
        return Str::startsWith(
            (string) $this->event_type,
            'refund.'
        );
    }

    public function isDisputeEvent(): bool
    {
        return Str::startsWith(
            (string) $this->event_type,
            'charge.dispute.'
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

    public function getEventLabelAttribute(): string
    {
        return Str::headline(
            str_replace(
                '.',
                ' ',
                (string) $this->event_type
            )
        );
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

    public function getDuplicateCountAttribute(): int
    {
        return max(
            0,
            (int) $this->delivery_count - 1
        );
    }

    public function getProcessingLeaseRemainingSecondsAttribute(): int
    {
        if ($this->processing_lease_expires_at === null) {
            return 0;
        }

        return max(
            0,
            $this->processing_lease_expires_at->getTimestamp()
                - now()->getTimestamp()
        );
    }

    public function getRetryRemainingSecondsAttribute(): int
    {
        if ($this->next_attempt_at === null) {
            return 0;
        }

        return max(
            0,
            $this->next_attempt_at->getTimestamp()
                - now()->getTimestamp()
        );
    }

    public function getProcessingDurationSecondsAttribute(): ?int
    {
        if (
            $this->processing_started_at === null
            || $this->processed_at === null
        ) {
            return null;
        }

        return max(
            0,
            $this->processed_at->getTimestamp()
                - $this->processing_started_at->getTimestamp()
        );
    }
}