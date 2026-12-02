<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;
use LogicException;

class PaymentEvent extends Model
{
    use HasFactory;

    /*
    |--------------------------------------------------------------------------
    | Model configuration
    |--------------------------------------------------------------------------
    */

    public $timestamps = false;

    protected $guarded = ['*'];

    protected $hidden = [
        'idempotency_key',
        'provider_event_id',
        'correlation_id',
        'metadata',
        'description',
        'actor_name',
        'performed_by',
    ];

    /*
    |--------------------------------------------------------------------------
    | Attribute casting
    |--------------------------------------------------------------------------
    */

    protected function casts(): array
    {
        return [
            'expected_amount_minor' => 'integer',

            'received_amount_minor' => 'integer',

            'is_customer_visible' => 'boolean',

            'metadata' => 'array',

            'occurred_at' => 'datetime',

            'created_at' => 'datetime',
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Financial audit protection
    |--------------------------------------------------------------------------
    |
    | Payment events are append-only records.
    | Existing records must not be modified or deleted
    | through normal Eloquent model operations.
    |
    */

    protected static function booted(): void
    {
        static::creating(function (PaymentEvent $event) {

            if (blank($event->public_id)) {
                $event->public_id = (string) Str::uuid();
            }

            if ($event->created_at === null) {
                $event->created_at = now();
            }

            if (blank($event->idempotency_key)) {
                throw new LogicException(
                    'Payment events require an idempotency key.'
                );
            }

            if (blank($event->event_type)) {
                throw new LogicException(
                    'Payment events require an event type.'
                );
            }

            if (blank($event->title)) {
                throw new LogicException(
                    'Payment events require a title.'
                );
            }

            if (
                $event->expected_amount_minor !== null
                && $event->expected_amount_minor < 0
            ) {
                throw new LogicException(
                    'Expected payment amount cannot be negative.'
                );
            }

            if (
                $event->received_amount_minor !== null
                && $event->received_amount_minor < 0
            ) {
                throw new LogicException(
                    'Received payment amount cannot be negative.'
                );
            }
        });

        static::updating(function (PaymentEvent $event) {
            throw new LogicException(
                'Financial audit events cannot be modified.'
            );
        });

        static::deleting(function (PaymentEvent $event) {
            throw new LogicException(
                'Financial audit events cannot be deleted.'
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

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(
            User::class,
            'performed_by'
        );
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

    public function scopeOfType(
        Builder $query,
        string $eventType
    ): Builder {
        return $query->where(
            'event_type',
            $eventType
        );
    }

    public function scopeFromSource(
        Builder $query,
        string $source
    ): Builder {
        return $query->where(
            'source',
            $source
        );
    }

    public function scopeCustomerVisible(
        Builder $query
    ): Builder {
        return $query->where(
            'is_customer_visible',
            true
        );
    }

    public function scopeChronological(
        Builder $query
    ): Builder {
        return $query
            ->orderBy('created_at')
            ->orderBy('id');
    }

    public function scopeLatestFirst(
        Builder $query
    ): Builder {
        return $query
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }

    public function scopeStatusChanges(
        Builder $query
    ): Builder {
        return $query
            ->whereNotNull('previous_status')
            ->whereNotNull('new_status')
            ->whereColumn(
                'previous_status',
                '!=',
                'new_status'
            );
    }

    public function scopeFinancialEvents(
        Builder $query
    ): Builder {
        return $query->whereIn('event_type', [
            'payment_verified',
            'payment_applied',
            'amount_mismatch',
            'duplicate_payment',
            'refund_requested',
            'refund_approved',
            'refund_completed',
            'refund_applied',
            'dispute_opened',
            'dispute_resolved',
        ]);
    }

    public function scopeReviewEvents(
        Builder $query
    ): Builder {
        return $query->whereIn('event_type', [
            'initialization_unknown',
            'verification_failed',
            'amount_mismatch',
            'currency_mismatch',
            'reference_mismatch',
            'duplicate_payment',
            'late_payment',
            'manual_review_required',
            'refund_submission_unknown',
            'refund_failed',
            'dispute_opened',
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Event state helpers
    |--------------------------------------------------------------------------
    */

    public function isCustomerVisible(): bool
    {
        return (bool) $this->is_customer_visible;
    }

    public function isSystemEvent(): bool
    {
        return $this->actor_type === 'system';
    }

    public function isAdminEvent(): bool
    {
        return $this->actor_type === 'admin';
    }

    public function isCustomerEvent(): bool
    {
        return $this->actor_type === 'customer';
    }

    public function isGatewayEvent(): bool
    {
        return in_array($this->source, [
            'paystack',
            'webhook',
            'verification',
        ], true);
    }

    public function hasStatusChanged(): bool
    {
        return $this->previous_status !== null
            && $this->new_status !== null
            && $this->previous_status !== $this->new_status;
    }

    public function hasAmountMismatch(): bool
    {
        return $this->expected_amount_minor !== null
            && $this->received_amount_minor !== null
            && $this->expected_amount_minor
                !== $this->received_amount_minor;
    }

    /*
    |--------------------------------------------------------------------------
    | Display attributes
    |--------------------------------------------------------------------------
    */

    public function getEventLabelAttribute(): string
    {
        return Str::headline(
            (string) $this->event_type
        );
    }

    public function getSourceLabelAttribute(): string
    {
        return match ($this->source) {
            'system' => 'VTB System',
            'paystack' => 'Paystack',
            'webhook' => 'Payment Webhook',
            'verification' => 'Payment Verification',
            'reconciliation' => 'Payment Reconciliation',
            'customer' => 'Customer',
            'admin' => 'Administrator',
            'callback' => 'Payment Callback',
            default => Str::headline(
                (string) $this->source
            ),
        };
    }

    public function getActorLabelAttribute(): string
    {
        if (filled($this->actor_name)) {
            return $this->actor_name;
        }

        return match ($this->actor_type) {
            'system' => 'VTB System',
            'admin' => 'Administrator',
            'customer' => 'Customer',
            'gateway' => 'Payment Provider',
            default => 'Unknown',
        };
    }

    public function getPreviousStatusLabelAttribute(): ?string
    {
        if ($this->previous_status === null) {
            return null;
        }

        return Str::headline(
            $this->previous_status
        );
    }

    public function getNewStatusLabelAttribute(): ?string
    {
        if ($this->new_status === null) {
            return null;
        }

        return Str::headline(
            $this->new_status
        );
    }

    public function getEventColorAttribute(): string
    {
        return match ($this->event_type) {

            'payment_verified',
            'payment_applied',
            'refund_completed',
            'refund_applied',
            'dispute_resolved'
                => 'green',

            'payment_created',
            'initialization_started',
            'payment_initialized',
            'transfer_account_generated',
            'webhook_received',
            'verification_started'
                => 'blue',

            'payment_pending',
            'refund_requested',
            'refund_approved',
            'refund_processing'
                => 'amber',

            'payment_failed',
            'verification_failed',
            'refund_failed',
            'dispute_opened'
                => 'red',

            'initialization_unknown',
            'amount_mismatch',
            'currency_mismatch',
            'reference_mismatch',
            'duplicate_payment',
            'late_payment',
            'manual_review_required',
            'refund_submission_unknown'
                => 'orange',

            default => 'gray',
        };
    }

    /*
    |--------------------------------------------------------------------------
    | Financial attributes
    |--------------------------------------------------------------------------
    */

    public function getExpectedAmountFormattedAttribute(): ?string
    {
        if ($this->expected_amount_minor === null) {
            return null;
        }

        return $this->formatMoney(
            $this->expected_amount_minor
        );
    }

    public function getReceivedAmountFormattedAttribute(): ?string
    {
        if ($this->received_amount_minor === null) {
            return null;
        }

        return $this->formatMoney(
            $this->received_amount_minor
        );
    }

    public function getAmountDifferenceMinorAttribute(): ?int
    {
        if (
            $this->expected_amount_minor === null
            || $this->received_amount_minor === null
        ) {
            return null;
        }

        return $this->received_amount_minor
            - $this->expected_amount_minor;
    }

    public function getAmountDifferenceFormattedAttribute(): ?string
    {
        $difference = $this->amount_difference_minor;

        if ($difference === null) {
            return null;
        }

        return $this->formatMoney($difference);
    }

    /*
    |--------------------------------------------------------------------------
    | Customer timeline representation
    |--------------------------------------------------------------------------
    |
    | Controllers must authorize ownership before
    | returning this information to a customer.
    |
    */

    public function toCustomerTimeline(): ?array
    {
        if (!$this->isCustomerVisible()) {
            return null;
        }

        return [
            'id' => $this->public_id,

            'title' => $this->title,

            'message' => $this->customer_message,

            'occurred_at' => (
                $this->occurred_at
                ?? $this->created_at
            )?->toIso8601String(),
        ];
    }

    /*
    |--------------------------------------------------------------------------
    | Money formatting
    |--------------------------------------------------------------------------
    */

    private function formatMoney(int $amountMinor): string
    {
        $negative = $amountMinor < 0;

        $absolute = abs($amountMinor);

        $whole = intdiv($absolute, 100);

        $fraction = str_pad(
            (string) ($absolute % 100),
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

        return ($negative ? '-' : '')
            . $symbol
            . $formatted
            . '.'
            . $fraction;
    }
}