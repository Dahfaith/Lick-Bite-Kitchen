<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\User;

class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isSuperAdmin() || $user->can('users.manage');
    }

    public function view(User $user, User $model): bool
    {
        return $user->isSuperAdmin() || $user->can('users.manage') || $user->id === $model->id;
    }

    public function create(User $user): bool
    {
        return $user->isSuperAdmin() || $user->can('users.manage');
    }

    public function update(User $user, User $model): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }

        if (! $user->can('users.manage')) {
            return false;
        }

        // Prevent non-super-admins from modifying super-admin accounts.
        return ! $model->hasRole(UserRole::SuperAdmin->value);
    }

    public function delete(User $user, User $model): bool
    {
        if ($user->id === $model->id) {
            return false;
        }

        if ($model->hasRole(UserRole::SuperAdmin->value)) {
            return false;
        }

        return $user->isSuperAdmin();
    }
}
