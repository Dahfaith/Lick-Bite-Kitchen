<?php

namespace App\Enums;

enum InventoryReservationType: string
{
    case OnlineCheckout = 'online_checkout';
    case OfflineConfirmation = 'offline_confirmation';

    public function label(): string
    {
        return match ($this) {
            self::OnlineCheckout => 'Online Checkout (15m Hold)',
            self::OfflineConfirmation => 'Offline Order (Staff Confirmation Hold)',
        };
    }
}
