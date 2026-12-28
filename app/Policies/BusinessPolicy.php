<?php

namespace App\Policies;

use App\Models\Business;
use App\Models\User;

class BusinessPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isSuperAdmin() || $user->can('businesses.view');
    }

    public function view(User $user, Business $business): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }

        return $user->can('businesses.view') && $user->hasBusinessAccess($business);
    }

    public function create(User $user): bool
    {
        return $user->isSuperAdmin();
    }

    public function update(User $user, Business $business): bool
    {
        return $user->isSuperAdmin()
            || ($user->can('businesses.update') && $user->hasBusinessAccess($business));
    }

    public function delete(User $user, Business $business): bool
    {
        return false;
    }
}
