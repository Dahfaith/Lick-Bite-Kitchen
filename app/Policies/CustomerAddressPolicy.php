<?php

namespace App\Policies;

use App\Models\CustomerAddress;
use App\Models\User;

class CustomerAddressPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->is_active;
    }

    public function view(User $user, CustomerAddress $address): bool
    {
        return $user->isSuperAdmin() || ($user->is_active && $address->user_id === $user->id);
    }

    public function create(User $user): bool
    {
        return $user->is_active;
    }

    public function update(User $user, CustomerAddress $address): bool
    {
        return $user->is_active && $address->user_id === $user->id;
    }

    public function delete(User $user, CustomerAddress $address): bool
    {
        return $user->is_active && $address->user_id === $user->id;
    }
}
