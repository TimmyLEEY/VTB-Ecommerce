<?php

namespace App\Enums;

enum FulfillmentStatus: string
{
    case Unfulfilled = 'unfulfilled';

    case Preparing = 'preparing';

    case Packed = 'packed';

    case AwaitingDispatch = 'awaiting_dispatch';

    case Shipped = 'shipped';

    case OutForDelivery = 'out_for_delivery';

    case Delivered = 'delivered';

    case DeliveryFailed = 'delivery_failed';

    case Returned = 'returned';

    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {

            self::Unfulfilled => 'Awaiting fulfillment',

            self::Preparing => 'Preparing your order',

            self::Packed => 'Packed',

            self::AwaitingDispatch => 'Awaiting dispatch',

            self::Shipped => 'Shipped',

            self::OutForDelivery => 'Out for delivery',

            self::Delivered => 'Delivered',

            self::DeliveryFailed => 'Delivery unsuccessful',

            self::Returned => 'Returned',

            self::Cancelled => 'Cancelled',

        };
    }
}