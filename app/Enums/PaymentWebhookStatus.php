<?php

namespace App\Enums;

enum PaymentWebhookStatus: string
{
    case Received = 'received';

    case Processing = 'processing';

    case Processed = 'processed';

    case RetryPending = 'retry_pending';

    case Failed = 'failed';

    case Ignored = 'ignored';

    case ReviewRequired = 'review_required';

    public function label(): string
    {
        return match ($this) {
            self::Received => 'Received',
            self::Processing => 'Processing',
            self::Processed => 'Processed',
            self::RetryPending => 'Retry Pending',
            self::Failed => 'Failed',
            self::Ignored => 'Ignored',
            self::ReviewRequired => 'Review Required',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Received => 'blue',

            self::Processing,
            self::RetryPending => 'amber',

            self::Processed => 'green',

            self::Failed => 'red',

            self::Ignored => 'gray',

            self::ReviewRequired => 'orange',
        };
    }

    public function isProcessed(): bool
    {
        return $this === self::Processed;
    }

    public function isProcessing(): bool
    {
        return $this === self::Processing;
    }

    public function isPending(): bool
    {
        return in_array($this, [
            self::Received,
            self::RetryPending,
        ], true);
    }

    public function isTerminal(): bool
    {
        return in_array($this, [
            self::Processed,
            self::Ignored,
        ], true);
    }

    public function requiresReview(): bool
    {
        return in_array($this, [
            self::Failed,
            self::ReviewRequired,
        ], true);
    }
}