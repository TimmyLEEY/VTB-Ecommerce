<?php

namespace App\Enums;

enum InventoryReservationStatus: string
{
    case Active = 'active';

    case Consumed = 'consumed';

    case Released = 'released';

    case Expired = 'expired';

    public function label(): string
    {
        return match ($this) {

            self::Active => 'Reserved',

            self::Consumed => 'Purchase completed',

            self::Released => 'Reservation released',

            self::Expired => 'Reservation expired',

        };
    }
}