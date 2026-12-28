<?php

namespace App\Policies;

use App\Enums\BusinessCode;
use App\Models\RestaurantCategory;
use App\Models\User;

class RestaurantCategoryPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isSuperAdmin()
            || ($user->can('restaurant.menu.manage') && $user->hasBusinessAccess(BusinessCode::LickAndBite));
    }

    public function view(User $user, RestaurantCategory $category): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, RestaurantCategory $category): bool
    {
        return $this->viewAny($user);
    }

    public function delete(User $user, RestaurantCategory $category): bool
    {
        return $this->viewAny($user);
    }
}
