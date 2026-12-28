<?php

namespace App\Models;

use Database\Factories\BranchInventoryFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property int $branch_id
 * @property int $jersey_variation_id
 * @property int $quantity
 * @property int $reserved_quantity
 * @property int $low_stock_threshold
 */
class BranchInventory extends Model
{
    /** @use HasFactory<BranchInventoryFactory> */
    use HasFactory;

    protected $fillable = [
        'branch_id',
        'jersey_variation_id',
        'quantity',
        'reserved_quantity',
        'low_stock_threshold',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'reserved_quantity' => 'integer',
            'low_stock_threshold' => 'integer',
        ];
    }

    public function availableQuantity(): int
    {
        return max(0, $this->quantity - $this->reserved_quantity);
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * @return BelongsTo<JerseyVariation, $this>
     */
    public function variation(): BelongsTo
    {
        return $this->belongsTo(JerseyVariation::class, 'jersey_variation_id');
    }

    /**
     * @return HasMany<InventoryReservation, $this>
     */
    public function reservations(): HasMany
    {
        return $this->hasMany(InventoryReservation::class);
    }

    /**
     * @return HasMany<InventoryAdjustment, $this>
     */
    public function adjustments(): HasMany
    {
        return $this->hasMany(InventoryAdjustment::class)->latest('created_at');
    }
}
