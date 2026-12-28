<?php

namespace App\Services\Admin;

use App\Models\AdminActivityLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class AdminAuditLogger
{
    /**
     * Record a sensitive administrative action without storing secrets or credentials.
     *
     * @param  array<string, mixed>|null  $metadata
     */
    public function log(
        ?User $actor,
        string $action,
        string $description,
        ?Model $subject = null,
        ?int $businessId = null,
        ?int $branchId = null,
        ?array $metadata = null,
    ): AdminActivityLog {
        return AdminActivityLog::query()->create([
            'actor_user_id' => $actor?->id,
            'action' => $action,
            'subject_type' => $subject !== null ? $subject::class : null,
            'subject_id' => $subject !== null ? (int) $subject->getKey() : null,
            'business_id' => $businessId,
            'branch_id' => $branchId,
            'description' => $description,
            'metadata' => $metadata,
            'ip_address' => request()->ip(),
            'created_at' => now(),
        ]);
    }
}
