<?php

namespace App\Policies;

use App\Enums\BusinessCode;
use App\Models\JerseyProduct;
use App\Models\User;

class JerseyProductPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isSuperAdmin()
            || ($user->can('jersey.catalogue.manage') && $user->hasBusinessAccess(BusinessCode::PitchAndThread));
    }

    public function view(User $user, JerseyProduct $product): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, JerseyProduct $product): bool
    {
        return $this->viewAny($user);
    }

    public function delete(User $user, JerseyProduct $product): bool
    {
        return $this->viewAny($user);
    }
}
