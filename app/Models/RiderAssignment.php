<?php

namespace App\Models;

use App\Enums\DeliveryAssignmentStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $order_id
 * @property int $rider_id
 * @property int|null $assigned_by_user_id
 * @property DeliveryAssignmentStatus $status
 * @property Carbon $assigned_at
 * @property Carbon|null $accepted_at
 * @property Carbon|null $picked_up_at
 * @property Carbon|null $in_transit_at
 * @property Carbon|null $delivered_at
 * @property Carbon|null $failed_at
 * @property Carbon|null $cancelled_at
 * @property string|null $failure_reason
 * @property string|null $notes
 * @property string|null $last_notified_status
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class RiderAssignment extends Model
{
    protected $fillable = [
        'order_id',
        'rider_id',
        'assigned_by_user_id',
        'status',
        'assigned_at',
        'accepted_at',
        'picked_up_at',
        'in_transit_at',
        'delivered_at',
        'failed_at',
        'cancelled_at',
        'failure_reason',
        'notes',
        'last_notified_status',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => DeliveryAssignmentStatus::class,
            'assigned_at' => 'datetime',
            'accepted_at' => 'datetime',
            'picked_up_at' => 'datetime',
            'in_transit_at' => 'datetime',
            'delivered_at' => 'datetime',
            'failed_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /**
     * @return BelongsTo<Rider, $this>
     */
    public function rider(): BelongsTo
    {
        return $this->belongsTo(Rider::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function assignedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by_user_id');
    }

    /**
     * @return HasMany<RiderLocation, $this>
     */
    public function locations(): HasMany
    {
        return $this->hasMany(RiderLocation::class)->orderByDesc('recorded_at');
    }

    /**
     * @return HasOne<RiderLocation, $this>
     */
    public function latestLocation(): HasOne
    {
        return $this->hasOne(RiderLocation::class)->latestOfMany('recorded_at');
    }
}
