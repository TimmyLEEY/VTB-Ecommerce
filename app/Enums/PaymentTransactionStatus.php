<?php

namespace App\Enums;

enum PaymentTransactionStatus: string
{
    case Created = 'created';

    case Initializing = 'initializing';

    case InitializationUnknown = 'initialization_unknown';

    case AwaitingPayment = 'awaiting_payment';

    case Pending = 'pending';

    case Processing = 'processing';

    case Successful = 'successful';

    case Failed = 'failed';

    case Abandoned = 'abandoned';

    case Expired = 'expired';

    case Cancelled = 'cancelled';

    case PartiallyRefunded = 'partially_refunded';

    case Refunded = 'refunded';

    case Disputed = 'disputed';

    case ReviewRequired = 'review_required';

    public function label(): string
    {
        return match ($this) {
            self::Created => 'Created',
            self::Initializing => 'Initializing',
            self::InitializationUnknown => 'Initialization Uncertain',
            self::AwaitingPayment => 'Awaiting Payment',
            self::Pending => 'Pending',
            self::Processing => 'Processing',
            self::Successful => 'Successful',
            self::Failed => 'Failed',
            self::Abandoned => 'Abandoned',
            self::Expired => 'Expired',
            self::Cancelled => 'Cancelled',
            self::PartiallyRefunded => 'Partially Refunded',
            self::Refunded => 'Refunded',
            self::Disputed => 'Disputed',
            self::ReviewRequired => 'Review Required',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Successful => 'green',

            self::Created,
            self::Initializing => 'blue',

            self::AwaitingPayment,
            self::Pending,
            self::Processing => 'amber',

            self::Failed,
            self::Disputed => 'red',

            self::InitializationUnknown,
            self::ReviewRequired => 'orange',

            self::PartiallyRefunded,
            self::Refunded => 'purple',

            self::Abandoned,
            self::Expired,
            self::Cancelled => 'gray',
        };
    }

    public function isSuccessful(): bool
    {
        return $this === self::Successful;
    }

    public function isInProgress(): bool
    {
        return in_array($this, [
            self::Created,
            self::Initializing,
            self::InitializationUnknown,
            self::AwaitingPayment,
            self::Pending,
            self::Processing,
        ], true);
    }

    public function hasReceivedFunds(): bool
    {
        return in_array($this, [
            self::Successful,
            self::PartiallyRefunded,
            self::Refunded,
            self::Disputed,
        ], true);
    }

    public function requiresReconciliation(): bool
    {
        return in_array($this, [
            self::Initializing,
            self::InitializationUnknown,
            self::AwaitingPayment,
            self::Pending,
            self::Processing,
            self::Failed,
            self::Abandoned,
            self::Expired,
            self::Cancelled,
            self::Disputed,
            self::ReviewRequired,
        ], true);
    }

    public function isUnderReview(): bool
    {
        return in_array($this, [
            self::InitializationUnknown,
            self::Disputed,
            self::ReviewRequired,
        ], true);
    }
}