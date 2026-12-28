<?php

namespace App\Filament\Resources\Users\Pages;

use App\Enums\UserRole;
use App\Filament\Resources\Users\UserResource;
use App\Models\User;
use App\Services\Admin\UserManagementService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Facades\Auth;

class CreateUser extends CreateRecord
{
    protected static string $resource = UserResource::class;

    protected function afterCreate(): void
    {
        $actor = Auth::user();

        if (! $this->record instanceof User || ! $actor instanceof User) {
            return;
        }

        $service = app(UserManagementService::class);
        $raw = $this->form->getRawState();
        $rawState = is_array($raw) ? $raw : $raw->toArray();

        $roleValue = is_string($rawState['assigned_role'] ?? null) ? $rawState['assigned_role'] : null;
        if ($roleValue !== null && ($role = UserRole::tryFrom($roleValue)) !== null) {
            $service->assignRole($this->record, $role, $actor);
        }

        $branchScope = is_array($rawState['branch_scope'] ?? null) ? array_values($rawState['branch_scope']) : [];
        if ($branchScope !== []) {
            $service->syncBranchAssignments($this->record, $branchScope, $actor);
        }
    }
}
