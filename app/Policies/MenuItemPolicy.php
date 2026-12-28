<?php

namespace App\Policies;

use App\Enums\BusinessCode;
use App\Models\MenuItem;
use App\Models\User;

class MenuItemPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isSuperAdmin()
            || ($user->can('restaurant.menu.manage') && $user->hasBusinessAccess(BusinessCode::LickAndBite));
    }

    public function view(User $user, MenuItem $item): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, MenuItem $item): bool
    {
        return $this->viewAny($user);
    }

    public function delete(User $user, MenuItem $item): bool
    {
        return $this->viewAny($user);
    }
}
