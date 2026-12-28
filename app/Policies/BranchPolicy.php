<?php

namespace App\Policies;

use App\Models\Branch;
use App\Models\User;

class BranchPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isSuperAdmin() || $user->can('branches.view');
    }

    public function view(User $user, Branch $branch): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }

        return $user->can('branches.view') && $user->hasBranchAccess($branch);
    }

    public function create(User $user): bool
    {
        return $user->isSuperAdmin() || $user->can('branches.create');
    }

    public function update(User $user, Branch $branch): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }

        return $user->can('branches.update') && $user->hasBranchAccess($branch);
    }

    public function delete(User $user, Branch $branch): bool
    {
        return $user->isSuperAdmin() || $user->can('branches.delete');
    }
}
