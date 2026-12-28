<?php

namespace App\Services\Admin;

use App\Enums\UserRole;
use App\Models\BranchUser;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UserManagementService
{
    public function __construct(
        private readonly AdminAuditLogger $audit,
    ) {}

    /**
     * Activate or deactivate a user account with super-admin and self-lockout safeguards.
     */
    public function setActiveState(User $target, bool $isActive, User $actor): User
    {
        if (! $actor->isSuperAdmin() && ! $actor->can('users.manage')) {
            throw new AuthorizationException('You do not have permission to manage user accounts.');
        }

        if ($target->hasRole(UserRole::SuperAdmin->value) && ! $actor->isSuperAdmin()) {
            throw new AuthorizationException('Only a Super Administrator can modify a Super Administrator account.');
        }

        if (! $isActive && $target->id === $actor->id) {
            throw ValidationException::withMessages([
                'is_active' => 'You cannot deactivate your own account.',
            ]);
        }

        if (! $isActive && $target->hasRole(UserRole::SuperAdmin->value)) {
            $otherActiveSuperAdmins = User::query()
                ->where('id', '!=', $target->id)
                ->where('is_active', true)
                ->role(UserRole::SuperAdmin->value)
                ->count();

            if ($otherActiveSuperAdmins === 0) {
                throw ValidationException::withMessages([
                    'is_active' => 'Cannot deactivate the last active Super Administrator.',
                ]);
            }
        }

        $target->update(['is_active' => $isActive]);

        $this->audit->log(
            actor: $actor,
            action: $isActive ? 'user.activated' : 'user.deactivated',
            description: ($isActive ? 'Activated' : 'Deactivated')." user account {$target->email}.",
            subject: $target,
            metadata: ['target_email' => $target->email, 'is_active' => $isActive],
        );

        return $target->fresh() ?? $target;
    }

    /**
     * Assign a single canonical Spatie role to a user with strict privilege-escalation protection.
     */
    public function assignRole(User $target, UserRole $role, User $actor): User
    {
        if (! $actor->isSuperAdmin() && ! $actor->can('roles.manage')) {
            throw new AuthorizationException('You do not have permission to assign roles.');
        }

        // Privilege escalation guard: non-super-admins can NEVER assign or alter super_admin
        if ($role === UserRole::SuperAdmin && ! $actor->isSuperAdmin()) {
            throw new AuthorizationException('Only a Super Administrator can assign the Super Administrator role.');
        }

        if ($target->hasRole(UserRole::SuperAdmin->value) && ! $actor->isSuperAdmin()) {
            throw new AuthorizationException('Only a Super Administrator can change roles of a Super Administrator.');
        }

        if ($target->hasRole(UserRole::SuperAdmin->value) && $role !== UserRole::SuperAdmin) {
            $otherActiveSuperAdmins = User::query()
                ->where('id', '!=', $target->id)
                ->where('is_active', true)
                ->role(UserRole::SuperAdmin->value)
                ->count();

            if ($otherActiveSuperAdmins === 0) {
                throw ValidationException::withMessages([
                    'role' => 'Cannot remove Super Administrator role from the last active Super Administrator.',
                ]);
            }
        }

        $previousRoles = $target->getRoleNames()->values()->all();
        $target->syncRoles([$role->value]);

        $this->audit->log(
            actor: $actor,
            action: 'user.role_updated',
            description: "Changed role for {$target->email} to {$role->label()}.",
            subject: $target,
            metadata: [
                'target_email' => $target->email,
                'previous_roles' => $previousRoles,
                'new_role' => $role->value,
            ],
        );

        return $target->fresh() ?? $target;
    }

    /**
     * Replace a user's branch assignments atomically.
     *
     * @param  list<array{branch_id: int, business_id?: int|null}>  $assignments
     */
    public function syncBranchAssignments(User $target, array $assignments, User $actor): void
    {
        if (! $actor->isSuperAdmin() && ! $actor->can('users.manage')) {
            throw new AuthorizationException('You do not have permission to manage branch assignments.');
        }

        if ($target->hasRole(UserRole::SuperAdmin->value) && ! $actor->isSuperAdmin()) {
            throw new AuthorizationException('Only a Super Administrator can modify a Super Administrator account.');
        }

        DB::transaction(function () use ($target, $assignments): void {
            BranchUser::query()->where('user_id', $target->id)->delete();

            $seen = [];
            foreach ($assignments as $row) {
                $branchId = (int) $row['branch_id'];
                $businessId = isset($row['business_id'])
                    ? (int) $row['business_id']
                    : null;

                $key = $branchId.':'.($businessId ?? 'all');
                if (isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;

                BranchUser::query()->create([
                    'user_id' => $target->id,
                    'branch_id' => $branchId,
                    'business_id' => $businessId,
                ]);
            }
        });

        $this->audit->log(
            actor: $actor,
            action: 'user.branches_synced',
            description: "Updated branch assignments for {$target->email}.",
            subject: $target,
            metadata: ['assignments' => $assignments],
        );
    }
}
