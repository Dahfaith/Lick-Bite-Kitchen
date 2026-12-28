<?php

namespace App\Filament\Resources\Users\Pages;

use App\Enums\UserRole;
use App\Filament\Resources\Users\UserResource;
use App\Models\BranchUser;
use App\Models\User;
use App\Services\Admin\UserManagementService;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Support\Facades\Auth;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        if ($this->record instanceof User) {
            $data['assigned_role'] = $this->record->getRoleNames()->first() ?? UserRole::Customer->value;
            $data['branch_scope'] = $this->record->branchAssignments()
                ->get(['branch_id', 'business_id'])
                ->map(fn (BranchUser $bu): array => [
                    'branch_id' => $bu->branch_id,
                    'business_id' => $bu->business_id,
                ])
                ->all();
        }

        return $data;
    }

    protected function afterSave(): void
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
            $currentRole = $this->record->getRoleNames()->first();
            if ($currentRole !== $role->value) {
                $service->assignRole($this->record, $role, $actor);
            }
        }

        $branchScope = is_array($rawState['branch_scope'] ?? null) ? array_values($rawState['branch_scope']) : [];
        $service->syncBranchAssignments($this->record, $branchScope, $actor);
    }
}
