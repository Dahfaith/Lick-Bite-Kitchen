<?php

namespace App\Policies;

use App\Models\Rider;
use App\Models\User;

class RiderPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isSuperAdmin()
            || $user->can('delivery.riders.manage')
            || $user->can('delivery.assignments.manage');
    }

    public function view(User $user, Rider $rider): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }

        if ($rider->user_id === $user->id) {
            return true;
        }

        if (! $user->can('delivery.riders.manage') && ! $user->can('delivery.assignments.manage')) {
            return false;
        }

        return $user->hasBranchAccess($rider->branch_id, $rider->business_id);
    }

    public function create(User $user): bool
    {
        return $user->isSuperAdmin() || $user->can('delivery.riders.manage');
    }

    public function update(User $user, Rider $rider): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }

        return $user->can('delivery.riders.manage')
            && $user->hasBranchAccess($rider->branch_id, $rider->business_id);
    }

    public function delete(User $user, Rider $rider): bool
    {
        return $user->isSuperAdmin();
    }
}
