<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Pivot;

class BusinessBranch extends Pivot
{
    protected $table = 'business_branch';

    public $incrementing = true;

    protected $fillable = [
        'business_id',
        'branch_id',
        'is_active',
        'reservation_capacity',
        'reservation_slot_minutes',
        'operating_hours_override',
        'settings',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'reservation_capacity' => 'integer',
            'reservation_slot_minutes' => 'integer',
            'operating_hours_override' => 'array',
            'settings' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Business, $this>
     */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
