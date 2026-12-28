<?php

namespace App\Policies;

use App\Enums\BusinessCode;
use App\Models\JerseyVariation;
use App\Models\User;

class JerseyVariationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isSuperAdmin()
            || ($user->can('jersey.catalogue.manage') && $user->hasBusinessAccess(BusinessCode::PitchAndThread));
    }

    public function view(User $user, JerseyVariation $variation): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, JerseyVariation $variation): bool
    {
        return $this->viewAny($user);
    }

    public function delete(User $user, JerseyVariation $variation): bool
    {
        return $this->viewAny($user);
    }
}
