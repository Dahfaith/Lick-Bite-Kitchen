<?php

namespace App\Policies;

use App\Models\DeliveryZone;
use App\Models\User;

class DeliveryZonePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isSuperAdmin() || $user->can('delivery.zones.manage');
    }

    public function view(User $user, DeliveryZone $zone): bool
    {
        return $user->isSuperAdmin()
            || ($user->can('delivery.zones.manage') && $user->hasBranchAccess($zone->branch_id));
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, DeliveryZone $zone): bool
    {
        return $this->view($user, $zone);
    }

    public function delete(User $user, DeliveryZone $zone): bool
    {
        return $this->view($user, $zone);
    }
}
