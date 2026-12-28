<?php

namespace App\Enums;

enum UserRole: string
{
    case SuperAdmin = 'super_admin';
    case RestaurantManager = 'restaurant_manager';
    case JerseyStoreManager = 'jersey_store_manager';
    case BranchManager = 'branch_manager';
    case Staff = 'staff';
    case DispatchRider = 'dispatch_rider';
    case Customer = 'customer';

    public function label(): string
    {
        return match ($this) {
            self::SuperAdmin => 'Super Administrator / Business Owner',
            self::RestaurantManager => 'Restaurant Manager',
            self::JerseyStoreManager => 'Jersey Store Manager',
            self::BranchManager => 'Branch Manager',
            self::Staff => 'Staff',
            self::DispatchRider => 'Dispatch Rider',
            self::Customer => 'Customer',
        };
    }

    /**
     * Roles permitted to sign in to the Filament admin panel.
     *
     * @return list<string>
     */
    public static function adminPanelRoles(): array
    {
        return [
            self::SuperAdmin->value,
            self::RestaurantManager->value,
            self::JerseyStoreManager->value,
            self::BranchManager->value,
            self::Staff->value,
        ];
    }

    /**
     * Roles inherently bound to a single business.
     */
    public function fixedBusinessCode(): ?BusinessCode
    {
        return match ($this) {
            self::RestaurantManager => BusinessCode::LickAndBite,
            self::JerseyStoreManager => BusinessCode::PitchAndThread,
            default => null,
        };
    }
}
