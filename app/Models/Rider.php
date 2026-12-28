<?php

namespace App\Models;

use App\Enums\DeliveryAssignmentStatus;
use Database\Factories\RiderFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property int $branch_id
 * @property int|null $business_id
 * @property string $vehicle_type
 * @property string|null $plate_number
 * @property string $phone
 * @property bool $is_available
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class Rider extends Model
{
    /** @use HasFactory<RiderFactory> */
    use HasFactory;

    protected $fillable = [
        'user_id',
        'branch_id',
        'business_id',
        'vehicle_type',
        'plate_number',
        'phone',
        'is_available',
        'is_active',
    ];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'vehicle_type' => 'Motorcycle',
        'is_available' => true,
        'is_active' => true,
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_available' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * @return BelongsTo<Business, $this>
     */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /**
     * @return HasMany<RiderAssignment, $this>
     */
    public function assignments(): HasMany
    {
        return $this->hasMany(RiderAssignment::class);
    }

    /**
     * @return HasMany<RiderAssignment, $this>
     */
    public function activeAssignments(): HasMany
    {
        return $this->hasMany(RiderAssignment::class)
            ->whereIn('status', DeliveryAssignmentStatus::activeValues());
    }

    /**
     * @return HasMany<RiderLocation, $this>
     */
    public function locations(): HasMany
    {
        return $this->hasMany(RiderLocation::class);
    }

    /**
     * @return HasOne<RiderLocation, $this>
     */
    public function latestLocation(): HasOne
    {
        return $this->hasOne(RiderLocation::class)->latestOfMany('recorded_at');
    }
}
