<?php

namespace App\Enums;

enum PaymentStatus: string
{
    case Unpaid = 'unpaid';

    case Pending = 'pending';

    case Paid = 'paid';

    case Failed = 'failed';

    case PartiallyRefunded = 'partially_refunded';

    case Refunded = 'refunded';

    case Disputed = 'disputed';

    case ReviewRequired = 'review_required';

    public function label(): string
    {
        return match ($this) {

            self::Unpaid => 'Awaiting payment',

            self::Pending => 'Payment pending',

            self::Paid => 'Paid',

            self::Failed => 'Payment failed',

            self::PartiallyRefunded => 'Partially refunded',

            self::Refunded => 'Refunded',

            self::Disputed => 'Payment disputed',

            self::ReviewRequired => 'Payment under review',

        };
    }
}