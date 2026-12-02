<?php

namespace App\Enums;

enum OrderStatus: string
{
    case AwaitingPayment = 'awaiting_payment';

    case Confirmed = 'confirmed';

    case Processing = 'processing';

    case Completed = 'completed';

    case Cancelled = 'cancelled';

    case Expired = 'expired';

    case OnHold = 'on_hold';

    public function label(): string
    {
        return match ($this) {

            self::AwaitingPayment => 'Awaiting payment',

            self::Confirmed => 'Order confirmed',

            self::Processing => 'Processing',

            self::Completed => 'Completed',

            self::Cancelled => 'Cancelled',

            self::Expired => 'Expired',

            self::OnHold => 'On hold',

        };
    }
}