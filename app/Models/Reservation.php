<?php

namespace App\Models;

use App\Enums\ReservationStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $reference
 * @property int $branch_id
 * @property int|null $user_id
 * @property string $customer_name
 * @property string $customer_phone
 * @property string|null $customer_email
 * @property Carbon $reservation_date
 * @property string $reservation_time
 * @property int $guest_count
 * @property bool $is_walk_in
 * @property ReservationStatus $status
 * @property string|null $special_requests
 * @property int|null $confirmed_by
 * @property Carbon|null $confirmed_at
 * @property string|null $cancellation_reason
 * @property string|null $notes
 */
class Reservation extends Model
{
    protected $fillable = [
        'reference',
        'branch_id',
        'user_id',
        'customer_name',
        'customer_phone',
        'customer_email',
        'reservation_date',
        'reservation_time',
        'guest_count',
        'is_walk_in',
        'status',
        'special_requests',
        'confirmed_by',
        'confirmed_at',
        'cancellation_reason',
        'notes',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'reservation_date' => 'date',
            'guest_count' => 'integer',
            'is_walk_in' => 'boolean',
            'status' => ReservationStatus::class,
            'confirmed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function confirmedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }
}
