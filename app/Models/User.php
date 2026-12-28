<?php

namespace App\Models;

use App\Enums\BusinessCode;
use App\Enums\UserRole;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Spatie\Permission\Traits\HasRoles;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string|null $phone
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property bool $is_active
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
#[Fillable(['name', 'email', 'phone', 'password', 'is_active'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements FilamentUser, MustVerifyEmail, PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable, PasskeyAuthenticatable, SoftDeletes, TwoFactorAuthenticatable;

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_active' => true,
    ];

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->is_active && $this->hasAnyRole(UserRole::adminPanelRoles());
    }

    public function isSuperAdmin(): bool
    {
        return $this->is_active && $this->hasRole(UserRole::SuperAdmin->value);
    }

    /**
     * @return HasMany<BranchUser, $this>
     */
    public function branchAssignments(): HasMany
    {
        return $this->hasMany(BranchUser::class);
    }

    /**
     * @return BelongsToMany<Branch, $this>
     */
    public function assignedBranches(): BelongsToMany
    {
        return $this->belongsToMany(Branch::class, 'branch_user')
            ->withPivot(['business_id'])
            ->withTimestamps();
    }

    /**
     * @return HasMany<CustomerAddress, $this>
     */
    public function addresses(): HasMany
    {
        return $this->hasMany(CustomerAddress::class);
    }

    /**
     * @return HasOne<Rider, $this>
     */
    public function riderProfile(): HasOne
    {
        return $this->hasOne(Rider::class);
    }

    /**
     * Determine whether this user is authorized to access a given business.
     */
    public function hasBusinessAccess(int|Business|BusinessCode $business): bool
    {
        if (! $this->is_active) {
            return false;
        }

        if ($this->isSuperAdmin()) {
            return true;
        }

        $businessModel = match (true) {
            $business instanceof Business => $business,
            $business instanceof BusinessCode => Business::query()->where('code', $business->value)->first(),
            default => Business::query()->find($business),
        };

        if (! $businessModel) {
            return false;
        }

        // Role-level fixed business boundaries (Restaurant Manager <-> Lick & Bite, Jersey Store Manager <-> Pitch & Thread)
        if ($this->hasRole(UserRole::RestaurantManager->value) && $businessModel->code === BusinessCode::LickAndBite) {
            return true;
        }

        if ($this->hasRole(UserRole::JerseyStoreManager->value) && $businessModel->code === BusinessCode::PitchAndThread) {
            return true;
        }

        // Branch managers and staff rely on explicit branch_user assignments (business_id = target or NULL for both at assigned branch)
        if ($this->hasAnyRole([UserRole::BranchManager->value, UserRole::Staff->value])) {
            return $this->branchAssignments()
                ->where(function ($query) use ($businessModel): void {
                    $query->where('business_id', $businessModel->id)
                        ->orWhereNull('business_id');
                })
                ->exists();
        }

        return false;
    }

    /**
     * Determine whether this user is authorized to access a given branch (optionally scoped to a business).
     */
    public function hasBranchAccess(int|Branch $branch, int|Business|BusinessCode|null $business = null): bool
    {
        if (! $this->is_active) {
            return false;
        }

        if ($this->isSuperAdmin()) {
            return true;
        }

        $branchId = $branch instanceof Branch ? $branch->id : $branch;

        $businessId = match (true) {
            $business instanceof Business => $business->id,
            $business instanceof BusinessCode => Business::query()->where('code', $business->value)->value('id'),
            is_int($business) => $business,
            default => null,
        };

        if ($businessId !== null && ! $this->hasBusinessAccess($businessId)) {
            return false;
        }

        // Restaurant / Jersey Store Managers with no branch_user rows have cross-branch access for their own business only;
        // if branch_user rows exist, they are restricted to those assigned branches.
        if ($this->hasAnyRole([UserRole::RestaurantManager->value, UserRole::JerseyStoreManager->value])) {
            $hasExplicitBranchAssignments = $this->branchAssignments()->exists();

            if (! $hasExplicitBranchAssignments) {
                if ($businessId === null) {
                    return true;
                }

                return $this->hasBusinessAccess($businessId);
            }
        }

        return $this->branchAssignments()
            ->where('branch_id', $branchId)
            ->when($businessId !== null, function ($query) use ($businessId): void {
                $query->where(function ($sub) use ($businessId): void {
                    $sub->where('business_id', $businessId)
                        ->orWhereNull('business_id');
                });
            })
            ->exists();
    }

    /**
     * Return all business IDs this user is authorized to access.
     *
     * @return list<int>
     */
    public function accessibleBusinessIds(): array
    {
        if (! $this->is_active) {
            return [];
        }

        if ($this->isSuperAdmin()) {
            return array_values(Business::query()->pluck('id')->map(fn ($id): int => (int) $id)->all());
        }

        $ids = [];

        if ($this->hasRole(UserRole::RestaurantManager->value)) {
            $id = Business::query()->where('code', BusinessCode::LickAndBite->value)->value('id');
            if ($id !== null) {
                $ids[] = (int) $id;
            }
        }

        if ($this->hasRole(UserRole::JerseyStoreManager->value)) {
            $id = Business::query()->where('code', BusinessCode::PitchAndThread->value)->value('id');
            if ($id !== null) {
                $ids[] = (int) $id;
            }
        }

        if ($this->hasAnyRole([UserRole::BranchManager->value, UserRole::Staff->value])) {
            $assignments = $this->branchAssignments()->get(['business_id']);

            if ($assignments->contains(fn (BranchUser $a): bool => $a->business_id === null)) {
                return array_values(Business::query()->pluck('id')->map(fn ($id): int => (int) $id)->all());
            }

            foreach ($assignments as $assignment) {
                if ($assignment->business_id !== null) {
                    $ids[] = (int) $assignment->business_id;
                }
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * Return all branch IDs this user is authorized to access.
     *
     * @return list<int>
     */
    public function accessibleBranchIds(int|Business|BusinessCode|null $business = null): array
    {
        if (! $this->is_active) {
            return [];
        }

        if ($this->isSuperAdmin()) {
            return array_values(Branch::query()->pluck('id')->map(fn ($id): int => (int) $id)->all());
        }

        $businessId = match (true) {
            $business instanceof Business => $business->id,
            $business instanceof BusinessCode => Business::query()->where('code', $business->value)->value('id'),
            is_int($business) => $business,
            default => null,
        };

        if ($businessId !== null && ! $this->hasBusinessAccess($businessId)) {
            return [];
        }

        if ($this->hasAnyRole([UserRole::RestaurantManager->value, UserRole::JerseyStoreManager->value])
            && ! $this->branchAssignments()->exists()
        ) {
            return array_values(Branch::query()->pluck('id')->map(fn ($id): int => (int) $id)->all());
        }

        return array_values(
            $this->branchAssignments()
                ->when($businessId !== null, function ($query) use ($businessId): void {
                    $query->where(function ($sub) use ($businessId): void {
                        $sub->where('business_id', $businessId)
                            ->orWhereNull('business_id');
                    });
                })
                ->pluck('branch_id')
                ->map(fn ($id): int => (int) $id)
                ->unique()
                ->all()
        );
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
            /* @chisel-2fa */
            'two_factor_confirmed_at' => 'datetime',
            /* @end-chisel-2fa */
        ];
    }
}
