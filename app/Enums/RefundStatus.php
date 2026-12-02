<?php

namespace App\Enums;

enum RefundStatus: string
{
    case Requested = 'requested';

    case Approved = 'approved';

    case Rejected = 'rejected';

    case Submitting = 'submitting';

    case SubmissionUnknown = 'submission_unknown';

    case Pending = 'pending';

    case Processing = 'processing';

    case NeedsAttention = 'needs_attention';

    case Processed = 'processed';

    case Failed = 'failed';

    case Cancelled = 'cancelled';

    case ReviewRequired = 'review_required';

    public function label(): string
    {
        return match ($this) {
            self::Requested => 'Requested',
            self::Approved => 'Approved',
            self::Rejected => 'Rejected',
            self::Submitting => 'Submitting',
            self::SubmissionUnknown => 'Submission Uncertain',
            self::Pending => 'Pending',
            self::Processing => 'Processing',
            self::NeedsAttention => 'Needs Attention',
            self::Processed => 'Processed',
            self::Failed => 'Failed',
            self::Cancelled => 'Cancelled',
            self::ReviewRequired => 'Review Required',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Requested,
            self::Approved,
            self::Submitting => 'blue',

            self::Pending,
            self::Processing => 'amber',

            self::Processed => 'green',

            self::Failed,
            self::Rejected => 'red',

            self::SubmissionUnknown,
            self::NeedsAttention,
            self::ReviewRequired => 'orange',

            self::Cancelled => 'gray',
        };
    }

    public function isProcessed(): bool
    {
        return $this === self::Processed;
    }

    public function isInProgress(): bool
    {
        return in_array($this, [
            self::Requested,
            self::Approved,
            self::Submitting,
            self::SubmissionUnknown,
            self::Pending,
            self::Processing,
            self::NeedsAttention,
        ], true);
    }

    public function requiresReconciliation(): bool
    {
        return in_array($this, [
            self::Submitting,
            self::SubmissionUnknown,
            self::Pending,
            self::Processing,
            self::NeedsAttention,
            self::Failed,
            self::ReviewRequired,
        ], true);
    }

    public function requiresReview(): bool
    {
        return in_array($this, [
            self::SubmissionUnknown,
            self::NeedsAttention,
            self::ReviewRequired,
        ], true);
    }

    public function isTerminal(): bool
    {
        return in_array($this, [
            self::Processed,
            self::Rejected,
            self::Cancelled,
        ], true);
    }
}