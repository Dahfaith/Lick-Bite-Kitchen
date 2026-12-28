<?php

namespace Database\Factories;

use App\Models\Branch;
use App\Models\DeliveryZone;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DeliveryZone>
 */
class DeliveryZoneFactory extends Factory
{
    protected $model = DeliveryZone::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'branch_id' => Branch::factory(),
            'name' => 'Zone '.fake()->unique()->lexify('??'),
            'description' => fake()->sentence(),
            'delivery_fee' => fake()->randomElement([1000.00, 1500.00, 2000.00, 2500.00]),
            'estimated_minutes' => 35,
            'is_active' => true,
        ];
    }
}
