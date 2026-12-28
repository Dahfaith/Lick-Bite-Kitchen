<?php

namespace App\Models;

use Database\Factories\JerseyVariationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property int $jersey_product_id
 * @property string $sku
 * @property string $size
 * @property string|null $edition
 * @property string|null $color
 * @property string|null $price_override
 * @property bool $is_active
 */
class JerseyVariation extends Model
{
    /** @use HasFactory<JerseyVariationFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'jersey_product_id',
        'sku',
        'size',
        'edition',
        'color',
        'price_override',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price_override' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    public function effectivePrice(): float
    {
        if ($this->price_override !== null) {
            return (float) $this->price_override;
        }

        return $this->product !== null ? (float) $this->product->base_price : 0.0;
    }

    public function displayLabel(): string
    {
        $parts = array_filter([$this->size, $this->edition, $this->color]);

        return implode(' / ', $parts);
    }

    /**
     * @return BelongsTo<JerseyProduct, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(JerseyProduct::class, 'jersey_product_id');
    }

    /**
     * @return HasMany<BranchInventory, $this>
     */
    public function branchInventories(): HasMany
    {
        return $this->hasMany(BranchInventory::class);
    }
}
