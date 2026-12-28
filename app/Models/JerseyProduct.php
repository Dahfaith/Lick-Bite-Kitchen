<?php

namespace App\Models;

use Database\Factories\JerseyProductFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property int $category_id
 * @property string $name
 * @property string $slug
 * @property string|null $team_or_club
 * @property string|null $season
 * @property string|null $description
 * @property string $base_price
 * @property bool $is_active
 * @property bool $is_featured
 */
class JerseyProduct extends Model
{
    /** @use HasFactory<JerseyProductFactory> */
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'category_id',
        'name',
        'slug',
        'team_or_club',
        'season',
        'description',
        'base_price',
        'is_active',
        'is_featured',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'base_price' => 'decimal:2',
            'is_active' => 'boolean',
            'is_featured' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<JerseyCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(JerseyCategory::class, 'category_id');
    }

    /**
     * @return HasMany<JerseyProductImage, $this>
     */
    public function images(): HasMany
    {
        return $this->hasMany(JerseyProductImage::class)->orderByDesc('is_primary')->orderBy('sort_order');
    }

    /**
     * @return HasMany<JerseyVariation, $this>
     */
    public function variations(): HasMany
    {
        return $this->hasMany(JerseyVariation::class);
    }
}
