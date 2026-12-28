<?php

namespace Database\Factories;

use App\Models\Branch;
use App\Models\Rider;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Rider>
 */
class RiderFactory extends Factory
{
    protected $model = Rider::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'branch_id' => Branch::query()->value('id') ?? Branch::factory(),
            'business_id' => null,
            'vehicle_type' => 'Motorcycle',
            'plate_number' => strtoupper(fake()->bothify('OSG-###??')),
            'phone' => fake()->numerify('080########'),
            'is_available' => true,
            'is_active' => true,
        ];
    }
}
