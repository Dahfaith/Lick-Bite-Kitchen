<?php

namespace App\Policies;

use App\Enums\BusinessCode;
use App\Models\JerseyCategory;
use App\Models\User;

class JerseyCategoryPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isSuperAdmin()
            || ($user->can('jersey.catalogue.manage') && $user->hasBusinessAccess(BusinessCode::PitchAndThread));
    }

    public function view(User $user, JerseyCategory $category): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, JerseyCategory $category): bool
    {
        return $this->viewAny($user);
    }

    public function delete(User $user, JerseyCategory $category): bool
    {
        return $this->viewAny($user);
    }
}
