<?php

namespace App\Policies;

use App\Models\RiderAssignment;
use App\Models\User;

class RiderAssignmentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isSuperAdmin() || $user->can('delivery.assignments.manage');
    }

    public function view(User $user, RiderAssignment $assignment): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }

        // Assigned dispatch rider may view ONLY their own assignment.
        if ($user->can('rider.deliveries.manage')
            && $assignment->rider !== null
            && $assignment->rider->user_id === $user->id
        ) {
            return true;
        }

        if (! $user->can('delivery.assignments.manage') || $assignment->order === null) {
            return false;
        }

        return $user->hasBranchAccess($assignment->order->branch_id, $assignment->order->business_id);
    }

    public function create(User $user): bool
    {
        return $user->isSuperAdmin() || $user->can('delivery.assignments.manage');
    }

    public function update(User $user, RiderAssignment $assignment): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }

        if (! $user->can('delivery.assignments.manage') || $assignment->order === null) {
            return false;
        }

        return $user->hasBranchAccess($assignment->order->branch_id, $assignment->order->business_id);
    }

    public function updateAsRider(User $user, RiderAssignment $assignment): bool
    {
        return $user->is_active
            && $user->can('rider.deliveries.manage')
            && $assignment->rider !== null
            && $assignment->rider->is_active
            && $assignment->rider->user_id === $user->id;
    }

    public function delete(User $user, RiderAssignment $assignment): bool
    {
        return false;
    }
}
