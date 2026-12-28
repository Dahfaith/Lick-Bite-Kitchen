<?php

namespace App\Models;

use App\Enums\InventoryAdjustmentType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $branch_inventory_id
 * @property int|null $user_id
 * @property int|null $order_id
 * @property InventoryAdjustmentType $type
 * @property int $quantity_change
 * @property int $quantity_before
 * @property int $quantity_after
 * @property string|null $reason
 * @property Carbon $created_at
 */
class InventoryAdjustment extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'branch_inventory_id',
        'user_id',
        'order_id',
        'type',
        'quantity_change',
        'quantity_before',
        'quantity_after',
        'reason',
        'created_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => InventoryAdjustmentType::class,
            'quantity_change' => 'integer',
            'quantity_before' => 'integer',
            'quantity_after' => 'integer',
            'created_at' => 'datetime',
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
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
