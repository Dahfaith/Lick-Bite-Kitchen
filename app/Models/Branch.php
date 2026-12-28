<?php

namespace App\Models;

use Database\Factories\BranchFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Branch extends Model
{
    /** @use HasFactory<BranchFactory> */
    use HasFactory;

    protected $fillable = [
        'name',
        'slug',
        'address',
        'city',
        'state',
        'phone',
        'email',
        'latitude',
        'longitude',
        'operating_hours',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'operating_hours' => 'array',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsToMany<Business, $this, BusinessBranch>
     */
    public function businesses(): BelongsToMany
    {
        return $this->belongsToMany(Business::class, 'business_branch')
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

    /**
     * @return HasMany<CustomerAddress, $this>
     */
    public function customerAddresses(): HasMany
    {
        return $this->hasMany(CustomerAddress::class);
    }
}
