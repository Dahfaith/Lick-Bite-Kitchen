<?php

namespace Database\Factories;

use App\Models\Branch;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Branch>
 */
class BranchFactory extends Factory
{
    protected $model = Branch::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $city = fake()->unique()->city();

        return [
            'name' => $city,
            'slug' => Str::slug($city),
            'address' => fake()->streetAddress(),
            'city' => $city,
            'state' => 'Osun',
            'phone' => fake()->phoneNumber(),
            'email' => fake()->safeEmail(),
            'latitude' => null,
            'longitude' => null,
            'operating_hours' => null,
            'is_active' => true,
        ];
    }
}
