<?php

namespace App\Models;

use App\Enums\BusinessCode;
use Database\Factories\BusinessFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property BusinessCode $code
 * @property string $name
 * @property string|null $tagline
 * @property string|null $logo_path
 * @property bool $allow_paystack
 * @property bool $allow_pay_on_delivery
 * @property bool $allow_pay_on_pickup
 * @property int|null $offline_confirmation_deadline_hours
 * @property array<string, mixed>|null $settings
 * @property bool $is_active
 */
class Business extends Model
{
    /** @use HasFactory<BusinessFactory> */
    use HasFactory;

    protected $fillable = [
        'code',
        'name',
        'tagline',
        'logo_path',
        'allow_paystack',
        'allow_pay_on_delivery',
        'allow_pay_on_pickup',
        'offline_confirmation_deadline_hours',
        'settings',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'code' => BusinessCode::class,
            'allow_paystack' => 'boolean',
            'allow_pay_on_delivery' => 'boolean',
            'allow_pay_on_pickup' => 'boolean',
            'offline_confirmation_deadline_hours' => 'integer',
            'settings' => 'array',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsToMany<Branch, $this, BusinessBranch>
     */
    public function branches(): BelongsToMany
    {
        return $this->belongsToMany(Branch::class, 'business_branch')
            ->using(BusinessBranch::class)
            ->withPivot([
                'id',
                'is_active',
                'reservation_capacity',
                'reservation_slot_minutes',
                'operating_hours_override',
                'settings',
            ])
            ->withTimestamps();
    }

    /**
     * @return HasMany<BusinessBranch, $this>
     */
    public function businessBranches(): HasMany
    {
        return $this->hasMany(BusinessBranch::class);
    }

    /**
     * @return HasMany<BranchUser, $this>
     */
    public function userAssignments(): HasMany
    {
        return $this->hasMany(BranchUser::class);
    }
}
