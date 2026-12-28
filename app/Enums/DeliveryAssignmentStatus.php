<?php

namespace App\Enums;

enum DeliveryAssignmentStatus: string
{
    case Assigned = 'assigned';
    case Accepted = 'accepted';
    case PickedUp = 'picked_up';
    case InTransit = 'in_transit';
    case Delivered = 'delivered';
    case Failed = 'failed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Assigned => 'Assigned',
            self::Accepted => 'Accepted',
            self::PickedUp => 'Picked Up',
            self::InTransit => 'Out for Delivery',
            self::Delivered => 'Delivered',
            self::Failed => 'Failed Attempt',
            self::Cancelled => 'Cancelled',
        };
    }

    /**
     * Statuses considered active (exclusively holding an order's dispatch slot).
     *
     * @return list<string>
     */
    public static function activeValues(): array
    {
        return [
            self::Assigned->value,
            self::Accepted->value,
            self::PickedUp->value,
            self::InTransit->value,
        ];
    }

    /**
     * Whether GPS location sharing is permitted for this assignment status.
     */
    public function isActiveForTracking(): bool
    {
        return in_array($this, [self::PickedUp, self::InTransit], true);
    }

    /**
     * @return list<self>
     */
    public function allowedNextStatuses(): array
    {
        return match ($this) {
            self::Assigned => [self::Accepted, self::Cancelled],
            self::Accepted => [self::PickedUp, self::Cancelled],
            self::PickedUp => [self::InTransit, self::Failed, self::Cancelled],
            self::InTransit => [self::Delivered, self::Failed, self::Cancelled],
            self::Delivered, self::Failed, self::Cancelled => [],
        };
    }

    public function canTransitionTo(self $next): bool
    {
        return in_array($next, $this->allowedNextStatuses(), true);
    }
}
