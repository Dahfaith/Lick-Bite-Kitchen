<?php

namespace Database\Factories;

use App\Models\MenuItem;
use App\Models\RestaurantCategory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<MenuItem>
 */
class MenuItemFactory extends Factory
{
    protected $model = MenuItem::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = rtrim(fake()->unique()->sentence(3), '.');

        return [
            'category_id' => RestaurantCategory::factory(),
            'name' => ucwords($name),
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(4)),
            'description' => fake()->sentence(12),
            'price' => fake()->randomElement([2500.00, 3500.00, 4500.00, 6000.00, 8500.00]),
            'image_path' => null,
            'is_available' => true,
            'is_featured' => false,
            'prep_time_minutes' => 20,
            'sort_order' => 0,
        ];
    }
}
