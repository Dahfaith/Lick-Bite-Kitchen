<?php

namespace App\Enums;

enum OrderStatus: string
{
    case Pending = 'pending';
    case Confirmed = 'confirmed';
    case Processing = 'processing';
    case ReadyForPickup = 'ready_for_pickup';
    case AssignedToRider = 'assigned_to_rider';
    case OutForDelivery = 'out_for_delivery';
    case Delivered = 'delivered';
    case Completed = 'completed';
    case Cancelled = 'cancelled';
    case RequiresAttention = 'requires_attention';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pending',
            self::Confirmed => 'Confirmed',
            self::Processing => 'Preparing',
            self::ReadyForPickup => 'Ready for Pickup',
            self::AssignedToRider => 'Assigned to Rider',
            self::OutForDelivery => 'Out for Delivery',
            self::Delivered => 'Delivered',
            self::Completed => 'Completed',
            self::Cancelled => 'Cancelled',
            self::RequiresAttention => 'Requires Attention',
        };
    }

    /**
     * Permitted next statuses based on fulfillment method.
     *
     * @return list<self>
     */
    public function allowedNextStatuses(FulfillmentMethod $fulfillment): array
    {
        return match ($this) {
            self::Pending => [self::Confirmed, self::Cancelled],
            self::Confirmed => [self::Processing, self::Cancelled],
            self::Processing => $fulfillment === FulfillmentMethod::Delivery
                ? [self::AssignedToRider, self::Cancelled]
                : [self::ReadyForPickup, self::Cancelled],
            self::ReadyForPickup => [self::Completed, self::Cancelled],
            self::AssignedToRider => [self::OutForDelivery, self::Cancelled],
            self::OutForDelivery => [self::Delivered, self::Cancelled],
            self::Delivered => [self::Completed],
            self::RequiresAttention => [self::Confirmed, self::Cancelled],
            self::Completed, self::Cancelled => [],
        };
    }

    public function canTransitionTo(self $next, FulfillmentMethod $fulfillment): bool
    {
        return in_array($next, $this->allowedNextStatuses($fulfillment), true);
    }
}
