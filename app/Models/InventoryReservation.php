<?php

namespace App\Models;

use App\Enums\InventoryReservationStatus;
use App\Enums\InventoryReservationType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $branch_inventory_id
 * @property int $order_id
 * @property InventoryReservationType $reservation_type
 * @property int $quantity
 * @property InventoryReservationStatus $status
 * @property Carbon $expires_at
 * @property Carbon|null $escalated_at
 * @property Carbon|null $resolved_at
 * @property Carbon $created_at
 */
class InventoryReservation extends Model
{
    protected $fillable = [
        'branch_inventory_id',
        'order_id',
        'reservation_type',
        'quantity',
        'status',
        'expires_at',
        'escalated_at',
        'resolved_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'reservation_type' => InventoryReservationType::class,
            'quantity' => 'integer',
            'status' => InventoryReservationStatus::class,
            'expires_at' => 'datetime',
            'escalated_at' => 'datetime',
            'resolved_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<BranchInventory, $this>
     */
    public function branchInventory(): BelongsTo
    {
        return $this->belongsTo(BranchInventory::class);
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
