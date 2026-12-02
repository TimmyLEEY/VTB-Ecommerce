<?php

namespace App\Models;

use App\Enums\RefundStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;
use LogicException;

class Refund extends Model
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
        'internal_note',
        'gateway_response',
        'metadata',
        'review_reason',
        'failure_reason',
        'last_verification_error',
        'requested_by',
        'approved_by',
        'rejected_by',
        'requested_by_name',
        'approved_by_name',
        'rejection_reason',
    ];

    /*
    |--------------------------------------------------------------------------
    | Default attributes
    |--------------------------------------------------------------------------
    */

    protected $attributes = [
        'provider' => 'paystack',
        'currency' => 'NGN',
        'status' => 'requested',
        'refunded_minor' => 0,
        'requires_review' => false,
        'verification_attempts' => 0,
    ];

    /*
    |--------------------------------------------------------------------------
    | Attribute casting
    |--------------------------------------------------------------------------
    */

    protected function casts(): array
    {
        return [
            'status' => RefundStatus::class,

            'amount_minor' => 'integer',
            'refunded_minor' => 'integer',

            'requires_review' => 'boolean',

            'verification_attempts' => 'integer',

            'requested_at' => 'datetime',
            'approved_at' => 'datetime',
            'rejected_at' => 'datetime',

            'submission_started_at' => 'datetime',
            'submitted_at' => 'datetime',

            'processing_at' => 'datetime',
            'processed_at' => 'datetime',

            'verified_at' => 'datetime',
            'applied_at' => 'datetime',

            'failed_at' => 'datetime',
            'cancelled_at' => 'datetime',

            'last_verification_at' => 'datetime',
            'next_verification_at' => 'datetime',

            'metadata' => 'array',
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Model events
    |--------------------------------------------------------------------------
    */

    protected static function booted(): void
    {
        static::creating(function (Refund $refund) {

            if (blank($refund->public_id)) {
                $refund->public_id = (string) Str::uuid();
            }

            if ($refund->requested_at === null) {
                $refund->requested_at = now();
            }

            if (blank($refund->reference)) {
                throw new LogicException(
                    'A refund reference is required.'
                );
            }

            if (
                blank($refund->idempotency_key)
                || !Str::isUuid($refund->idempotency_key)
            ) {
                throw new LogicException(
                    'A valid refund idempotency key is required.'
                );
            }

            if (blank($refund->reason)) {
                throw new LogicException(
                    'A refund reason is required.'
                );
            }

            if ($refund->status !== RefundStatus::Requested) {
                throw new LogicException(
                    'New refunds must begin in requested status.'
                );
            }

            if ($refund->refunded_minor !== 0) {
                throw new LogicException(
                    'New refunds cannot contain refunded funds.'
                );
            }
        });

        static::saving(function (Refund $refund) {

            if ($refund->amount_minor <= 0) {
                throw new LogicException(
                    'Refund amount must be greater than zero.'
                );
            }

            if (
                $refund->refunded_minor < 0
                || $refund->refunded_minor > $refund->amount_minor
            ) {
                throw new LogicException(
                    'Invalid refunded amount.'
                );
            }

            if (!in_array($refund->refund_type, [
                'full',
                'partial',
            ], true)) {
                throw new LogicException(
                    'Invalid refund type.'
                );
            }

            if ($refund->currency !== 'NGN') {
                throw new LogicException(
                    'Unsupported refund currency.'
                );
            }

            if (
                $refund->applied_at !== null
                && (
                    $refund->verified_at === null
                    || $refund->processed_at === null
                    || $refund->refunded_minor
                        !== $refund->amount_minor
                )
            ) {
                throw new LogicException(
                    'Only verified and completed refunds may be applied.'
                );
            }
        });

        static::updating(function (Refund $refund) {

            $immutable = [
                'public_id',
                'reference',
                'idempotency_key',
                'order_id',
                'payment_id',
                'provider',
                'environment',
                'merchant_account',
                'currency',
                'amount_minor',
                'refund_type',
                'requested_at',
            ];

            foreach ($immutable as $attribute) {
                if ($refund->isDirty($attribute)) {
                    throw new LogicException(
                        "Refund attribute {$attribute} cannot be modified."
                    );
                }
            }

            if (
                $refund->getOriginal('applied_at') !== null
                && $refund->isDirty([
                    'applied_at',
                    'refunded_minor',
                ])
            ) {
                throw new LogicException(
                    'Applied refund balances cannot be modified.'
                );
            }
        });

        static::deleting(function (Refund $refund) {
            throw new LogicException(
                'Financial refund records cannot be deleted.'
            );
        });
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

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'requested_by'
        );
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'approved_by'
        );
    }

    public function rejectedBy(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'rejected_by'
        );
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

    public function scopeForPayment(
        Builder $query,
        int $paymentId
    ): Builder {
        return $query->where('payment_id', $paymentId);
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

    public function scopeRequested(
        Builder $query
    ): Builder {
        return $query->where(
            'status',
            RefundStatus::Requested->value
        );
    }

    public function scopeApproved(
        Builder $query
    ): Builder {
        return $query->where(
            'status',
            RefundStatus::Approved->value
        );
    }

    public function scopeProcessed(
        Builder $query
    ): Builder {
        return $query
            ->where(
                'status',
                RefundStatus::Processed->value
            )
            ->whereNotNull('processed_at')
            ->whereNotNull('verified_at')
            ->whereColumn(
                'refunded_minor',
                'amount_minor'
            )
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
            RefundStatus::Requested->value,
            RefundStatus::Approved->value,
            RefundStatus::Submitting->value,
            RefundStatus::SubmissionUnknown->value,
            RefundStatus::Pending->value,
            RefundStatus::Processing->value,
            RefundStatus::NeedsAttention->value,
        ]);
    }

    public function scopeRequiresReview(
        Builder $query
    ): Builder {
        return $query->where(function (Builder $query) {
            $query
                ->where('requires_review', true)
                ->orWhereIn('status', [
                    RefundStatus::SubmissionUnknown->value,
                    RefundStatus::NeedsAttention->value,
                    RefundStatus::ReviewRequired->value,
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

    public function scopeFull(
        Builder $query
    ): Builder {
        return $query->where('refund_type', 'full');
    }

    public function scopePartial(
        Builder $query
    ): Builder {
        return $query->where('refund_type', 'partial');
    }

    /*
    |--------------------------------------------------------------------------
    | Refund state helpers
    |--------------------------------------------------------------------------
    */

    public function isRequested(): bool
    {
        return $this->status === RefundStatus::Requested;
    }

    public function isApproved(): bool
    {
        return $this->status === RefundStatus::Approved
            && $this->approved_at !== null;
    }

    public function isRejected(): bool
    {
        return $this->status === RefundStatus::Rejected;
    }

    public function isPending(): bool
    {
        return $this->status === RefundStatus::Pending;
    }

    public function isProcessing(): bool
    {
        return $this->status === RefundStatus::Processing;
    }

    public function isProcessed(): bool
    {
        return $this->status === RefundStatus::Processed
            && $this->processed_at !== null
            && $this->verified_at !== null
            && $this->amount_minor > 0
            && $this->refunded_minor === $this->amount_minor;
    }

    public function isFailed(): bool
    {
        return $this->status === RefundStatus::Failed;
    }

    public function isCancelled(): bool
    {
        return $this->status === RefundStatus::Cancelled;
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
        return (bool) $this->requires_review
            || ($this->status?->requiresReview() ?? false);
    }

    public function isFullRefund(): bool
    {
        return $this->refund_type === 'full';
    }

    public function isPartialRefund(): bool
    {
        return $this->refund_type === 'partial';
    }

    public function hasProviderRefund(): bool
    {
        return $this->provider_refund_id !== null;
    }

    public function hasBeenSubmitted(): bool
    {
        return $this->submitted_at !== null
            || $this->hasProviderRefund();
    }

    public function hasSubmissionStarted(): bool
    {
        return $this->submission_started_at !== null;
    }

    /*
    |--------------------------------------------------------------------------
    | Preliminary workflow eligibility
    |--------------------------------------------------------------------------
    |
    | These helpers do not authorize financial operations.
    | The refund service must independently validate
    | permissions, balances and database state.
    |
    */

    public function canBeApproved(): bool
    {
        return $this->isRequested()
            && !$this->isUnderReview()
            && !$this->hasSubmissionStarted()
            && !$this->hasBeenSubmitted()
            && !$this->isApplied()
            && $this->amount_minor > 0
            && $this->refunded_minor === 0;
    }

    public function canBeRejected(): bool
    {
        return $this->isRequested()
            && !$this->hasSubmissionStarted()
            && !$this->hasBeenSubmitted()
            && !$this->isApplied()
            && $this->refunded_minor === 0;
    }

    public function canBeSubmitted(): bool
    {
        return $this->isApproved()
            && $this->approved_by !== null
            && !$this->isUnderReview()
            && !$this->hasSubmissionStarted()
            && !$this->hasBeenSubmitted()
            && !$this->isApplied()
            && $this->amount_minor > 0
            && $this->refunded_minor === 0;
    }

    public function canBeCancelled(): bool
    {
        return in_array($this->status, [
            RefundStatus::Requested,
            RefundStatus::Approved,
        ], true)
            && !$this->hasSubmissionStarted()
            && !$this->hasBeenSubmitted()
            && !$this->isApplied()
            && $this->refunded_minor === 0;
    }

    public function canBeApplied(): bool
    {
        return $this->isProcessed()
            && !$this->isApplied()
            && !$this->isUnderReview()
            && $this->hasProviderRefund();
    }

    /*
    |--------------------------------------------------------------------------
    | Financial attributes
    |--------------------------------------------------------------------------
    */

    public function getOutstandingMinorAttribute(): int
    {
        return max(
            0,
            (int) $this->amount_minor
                - (int) $this->refunded_minor
        );
    }

    public function getAmountFormattedAttribute(): string
    {
        return $this->formatMoney(
            (int) $this->amount_minor
        );
    }

    public function getRefundedFormattedAttribute(): string
    {
        return $this->formatMoney(
            (int) $this->refunded_minor
        );
    }

    public function getOutstandingFormattedAttribute(): string
    {
        return $this->formatMoney(
            $this->outstanding_minor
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

    public function getRefundTypeLabelAttribute(): string
    {
        return match ($this->refund_type) {
            'full' => 'Full Refund',
            'partial' => 'Partial Refund',
            default => 'Unknown',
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

    public function getRequesterLabelAttribute(): string
    {
        return filled($this->requested_by_name)
            ? $this->requested_by_name
            : 'Unknown';
    }

    public function getApproverLabelAttribute(): ?string
    {
        if ($this->approved_at === null) {
            return null;
        }

        return filled($this->approved_by_name)
            ? $this->approved_by_name
            : 'Administrator';
    }

    /*
    |--------------------------------------------------------------------------
    | Customer-facing status
    |--------------------------------------------------------------------------
    */

    public function getCustomerStatusLabelAttribute(): string
    {
        if ($this->isUnderReview()) {
            return 'Under Review';
        }

        return match ($this->status) {
            RefundStatus::Requested => 'Refund Requested',

            RefundStatus::Approved => 'Refund Approved',

            RefundStatus::Submitting,
            RefundStatus::Pending,
            RefundStatus::Processing => 'Refund Processing',

            RefundStatus::Processed => $this->isApplied()
                ? 'Refund Completed'
                : 'Refund Processing',

            RefundStatus::Rejected => 'Refund Declined',

            RefundStatus::Cancelled => 'Refund Cancelled',

            RefundStatus::Failed => 'Refund Requires Attention',

            default => 'Under Review',
        };
    }

    /*
    |--------------------------------------------------------------------------
    | Customer representation
    |--------------------------------------------------------------------------
    |
    | Controllers must authorize ownership before
    | returning this information.
    |
    */

    public function toCustomerSummary(): array
    {
        return [
            'id' => $this->public_id,

            'reference' => $this->reference,

            'type' => $this->refund_type,

            'type_label' => $this->refund_type_label,

            'currency' => $this->currency,

            'amount' => $this->amount_formatted,

            'refunded' => $this->isApplied()
                ? $this->refunded_formatted
                : $this->formatMoney(0),

            'status' => $this->customer_status_label,

            'message' => $this->customer_note,

            'requested_at' =>
                $this->requested_at?->toIso8601String(),

            'completed_at' => $this->isApplied()
                ? $this->processed_at?->toIso8601String()
                : null,
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Money formatting
    |--------------------------------------------------------------------------
    */

    private function formatMoney(int $amountMinor): string
    {
        if ($amountMinor < 0) {
            throw new LogicException(
                'Refund amounts cannot be negative.'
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