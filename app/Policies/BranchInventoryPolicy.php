<?php

namespace App\Policies;

use App\Enums\BusinessCode;
use App\Models\BranchInventory;
use App\Models\User;

class BranchInventoryPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isSuperAdmin()
            || ($user->can('jersey.inventory.view') && $user->hasBusinessAccess(BusinessCode::PitchAndThread));
    }

    public function view(User $user, BranchInventory $inventory): bool
    {
        return $user->isSuperAdmin()
            || ($user->can('jersey.inventory.view') && $user->hasBranchAccess($inventory->branch_id, BusinessCode::PitchAndThread));
    }

    public function create(User $user): bool
    {
        return $user->isSuperAdmin()
            || ($user->can('jersey.inventory.manage') && $user->hasBusinessAccess(BusinessCode::PitchAndThread));
    }

    public function update(User $user, BranchInventory $inventory): bool
    {
        return $user->isSuperAdmin()
            || ($user->can('jersey.inventory.manage') && $user->hasBranchAccess($inventory->branch_id, BusinessCode::PitchAndThread));
    }

    public function delete(User $user, BranchInventory $inventory): bool
    {
        return false;
    }
}
