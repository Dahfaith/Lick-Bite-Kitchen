<?php

namespace Database\Factories;

use App\Models\JerseyCategory;
use App\Models\JerseyProduct;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<JerseyProduct>
 */
class JerseyProductFactory extends Factory
{
    protected $model = JerseyProduct::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = rtrim(fake()->unique()->sentence(3), '.');

        return [
            'category_id' => JerseyCategory::factory(),
            'name' => ucwords($name),
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(4)),
            'team_or_club' => fake()->randomElement(['Arsenal', 'Real Madrid', 'Barcelona', 'Super Eagles', 'Chelsea', 'Liverpool']),
            'season' => '2025/26',
            'description' => fake()->sentence(12),
            'base_price' => fake()->randomElement([18000.00, 22000.00, 25000.00, 30000.00]),
            'is_active' => true,
            'is_featured' => false,
        ];
    }
}
