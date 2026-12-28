<?php

namespace App\Enums;

enum InventoryReservationStatus: string
{
    case Active = 'active';
    case Converted = 'converted';
    case Released = 'released';
    case Expired = 'expired';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Active Hold',
            self::Converted => 'Converted to Sale',
            self::Released => 'Released',
            self::Expired => 'Expired',
        };
    }
}
