<?php

namespace App\Enums;

enum PaymentMethod: string
{
    case Paystack = 'paystack';
    case PayOnDelivery = 'pay_on_delivery';
    case PayOnPickup = 'pay_on_pickup';

    public function label(): string
    {
        return match ($this) {
            self::Paystack => 'Pay Online (Paystack)',
            self::PayOnDelivery => 'Pay on Delivery',
            self::PayOnPickup => 'Pay on Pickup',
        };
    }
}
