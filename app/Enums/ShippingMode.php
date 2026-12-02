<?php

namespace App\Enums;

enum ShippingMode: string
{
    case Manual = 'manual';

    case Automatic = 'automatic';

    public function label(): string
    {
        return match ($this) {

            self::Manual => 'Manual delivery arrangement',

            self::Automatic => 'Automatic delivery',

        };
    }
}