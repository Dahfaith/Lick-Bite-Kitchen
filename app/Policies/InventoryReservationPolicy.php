<?php

namespace App\Policies;

use App\Enums\BusinessCode;
use App\Models\InventoryReservation;
use App\Models\User;

class InventoryReservationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isSuperAdmin()
            || ($user->can('jersey.inventory.view') && $user->hasBusinessAccess(BusinessCode::PitchAndThread));
    }

    public function view(User $user, InventoryReservation $reservation): bool
    {
        return $user->isSuperAdmin()
            || ($user->can('jersey.inventory.view')
                && $reservation->branchInventory !== null
                && $user->hasBranchAccess($reservation->branchInventory->branch_id, BusinessCode::PitchAndThread));
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, InventoryReservation $reservation): bool
    {
        return false;
    }

    public function delete(User $user, InventoryReservation $reservation): bool
    {
        return false;
    }
}
