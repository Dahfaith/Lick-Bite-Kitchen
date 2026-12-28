<?php

namespace App\Policies;

use App\Models\AdminActivityLog;
use App\Models\User;

class AdminActivityLogPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isSuperAdmin() || $user->can('reports.view');
    }

    public function view(User $user, AdminActivityLog $log): bool
    {
        if ($user->isSuperAdmin()) {
            return true;
        }

        if (! $user->can('reports.view')) {
            return false;
        }

        if ($log->branch_id !== null && ! $user->hasBranchAccess($log->branch_id, $log->business_id)) {
            return false;
        }

        if ($log->business_id !== null && ! $user->hasBusinessAccess($log->business_id)) {
            return false;
        }

        return true;
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user, AdminActivityLog $log): bool
    {
        return false;
    }

    public function delete(User $user, AdminActivityLog $log): bool
    {
        return false;
    }
}
