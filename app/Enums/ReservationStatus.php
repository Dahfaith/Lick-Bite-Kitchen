<?php

namespace App\Enums;

enum ReservationStatus: string
{
    case Pending = 'pending';
    case Confirmed = 'confirmed';
    case Seated = 'seated';
    case Completed = 'completed';
    case Rejected = 'rejected';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pending',
            self::Confirmed => 'Confirmed',
            self::Seated => 'Seated',
            self::Completed => 'Completed',
            self::Rejected => 'Rejected',
            self::Cancelled => 'Cancelled',
        };
    }

    /**
     * Statuses that count toward active dining room guest capacity.
     *
     * @return list<string>
     */
    public static function capacityOccupyingValues(): array
    {
        return [
            self::Pending->value,
            self::Confirmed->value,
            self::Seated->value,
        ];
    }
}
