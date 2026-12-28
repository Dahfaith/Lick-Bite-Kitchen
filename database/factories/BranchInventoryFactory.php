<?php

namespace Database\Factories;

use App\Models\Branch;
use App\Models\BranchInventory;
use App\Models\JerseyVariation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BranchInventory>
 */
class BranchInventoryFactory extends Factory
{
    protected $model = BranchInventory::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'branch_id' => Branch::factory(),
            'jersey_variation_id' => JerseyVariation::factory(),
            'quantity' => 10,
            'reserved_quantity' => 0,
            'low_stock_threshold' => 3,
        ];
    }
}
