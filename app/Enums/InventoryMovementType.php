<?php

namespace App\Enums;

enum InventoryMovementType: string
{
    case OpeningBalance = 'opening_balance';

    case Reservation = 'reservation';

    case ReservationRelease = 'reservation_release';

    case ReservationExpiry = 'reservation_expiry';

    case Sale = 'sale';

    case Restock = 'restock';

    case ReturnRestock = 'return_restock';

    case AdjustmentIncrease = 'adjustment_increase';

    case AdjustmentDecrease = 'adjustment_decrease';

    case Damage = 'damage';

    case Loss = 'loss';

    public function label(): string
    {
        return match ($this) {

            self::OpeningBalance => 'Opening stock balance',

            self::Reservation => 'Stock reserved',

            self::ReservationRelease => 'Reservation released',

            self::ReservationExpiry => 'Reservation expired',

            self::Sale => 'Product sold',

            self::Restock => 'New stock received',

            self::ReturnRestock => 'Returned product restocked',

            self::AdjustmentIncrease => 'Stock increased',

            self::AdjustmentDecrease => 'Stock decreased',

            self::Damage => 'Damaged stock removed',

            self::Loss => 'Missing stock removed',

        };
    }
}