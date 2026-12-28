<?php

namespace App\Enums;

enum InventoryAdjustmentType: string
{
    case Restock = 'restock';
    case Sale = 'sale';
    case Hold = 'hold';
    case Release = 'release';
    case ExpiryRelease = 'expiry_release';
    case Damage = 'damage';
    case Correction = 'correction';
    case Return = 'return';

    public function label(): string
    {
        return match ($this) {
            self::Restock => 'Restock',
            self::Sale => 'Sale Deduction',
            self::Hold => 'Reservation Hold',
            self::Release => 'Reservation Release',
            self::ExpiryRelease => 'Expired Hold Release',
            self::Damage => 'Damaged / Lost',
            self::Correction => 'Manual Correction',
            self::Return => 'Customer Return',
        };
    }
}
