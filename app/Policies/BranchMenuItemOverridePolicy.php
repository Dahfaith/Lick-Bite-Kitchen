<?php

namespace App\Policies;

use App\Enums\BusinessCode;
use App\Models\BranchMenuItemOverride;
use App\Models\User;

class BranchMenuItemOverridePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isSuperAdmin()
            || ($user->can('restaurant.availability.override') && $user->hasBusinessAccess(BusinessCode::LickAndBite));
    }

    public function view(User $user, BranchMenuItemOverride $override): bool
    {
        return $user->isSuperAdmin()
            || ($user->can('restaurant.availability.override') && $user->hasBranchAccess($override->branch_id, BusinessCode::LickAndBite));
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, BranchMenuItemOverride $override): bool
    {
        return $this->view($user, $override);
    }

    public function delete(User $user, BranchMenuItemOverride $override): bool
    {
        return $this->view($user, $override);
    }
}
