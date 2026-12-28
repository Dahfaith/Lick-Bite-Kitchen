<?php

namespace App\Policies;

use App\Enums\BusinessCode;
use App\Models\InventoryAdjustment;
use App\Models\User;

class InventoryAdjustmentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isSuperAdmin()
            || ($user->can('jersey.inventory.view') && $user->hasBusinessAccess(BusinessCode::PitchAndThread));
    }

    public function view(User $user, InventoryAdjustment $adjustment): bool
    {
        return $user->isSuperAdmin()
            || ($user->can('jersey.inventory.view')
                && $adjustment->branchInventory !== null
                && $user->hasBranchAccess($adjustment->branchInventory->branch_id, BusinessCode::PitchAndThread));
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, InventoryAdjustment $adjustment): bool
    {
        return false;
    }

    public function delete(User $user, InventoryAdjustment $adjustment): bool
    {
        return false;
    }
}
