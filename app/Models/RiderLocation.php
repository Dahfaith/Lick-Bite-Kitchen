<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $rider_id
 * @property int $rider_assignment_id
 * @property string $latitude
 * @property string $longitude
 * @property float|null $accuracy_meters
 * @property float|null $heading
 * @property Carbon $recorded_at
 * @property Carbon $created_at
 */
class RiderLocation extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'rider_id',
        'rider_assignment_id',
        'latitude',
        'longitude',
        'accuracy_meters',
        'heading',
        'recorded_at',
        'created_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'accuracy_meters' => 'float',
            'heading' => 'float',
            'recorded_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Rider, $this>
     */
    public function rider(): BelongsTo
    {
        return $this->belongsTo(Rider::class);
    }

    /**
     * @return BelongsTo<RiderAssignment, $this>
     */
    public function assignment(): BelongsTo
    {
        return $this->belongsTo(RiderAssignment::class, 'rider_assignment_id');
    }
}
