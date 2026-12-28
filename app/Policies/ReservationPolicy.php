<?php

namespace App\Policies;

use App\Enums\BusinessCode;
use App\Models\Reservation;
use App\Models\User;

class ReservationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isSuperAdmin()
            || ($user->can('restaurant.reservations.manage') && $user->hasBusinessAccess(BusinessCode::LickAndBite));
    }

    public function view(User $user, Reservation $reservation): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }

        if ($reservation->user_id !== null && $reservation->user_id === $user->id) {
            return true;
        }

        return $user->can('restaurant.reservations.manage')
            && $user->hasBranchAccess($reservation->branch_id, BusinessCode::LickAndBite);
    }

    public function create(User $user): bool
    {
        return $user->is_active;
    }

    public function update(User $user, Reservation $reservation): bool
    {
        return $user->isSuperAdmin()
            || ($user->can('restaurant.reservations.manage')
                && $user->hasBranchAccess($reservation->branch_id, BusinessCode::LickAndBite));
    }

    public function delete(User $user, Reservation $reservation): bool
    {
        return $user->isSuperAdmin();
    }
}
