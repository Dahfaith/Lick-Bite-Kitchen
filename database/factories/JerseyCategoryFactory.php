<?php

namespace Database\Factories;

use App\Models\Business;
use App\Models\JerseyCategory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<JerseyCategory>
 */
class JerseyCategoryFactory extends Factory
{
    protected $model = JerseyCategory::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = rtrim(fake()->unique()->sentence(2), '.');

        return [
            'business_id' => Business::factory(),
            'name' => ucwords($name),
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(4)),
            'description' => fake()->sentence(),
            'image_path' => null,
            'sort_order' => 0,
            'is_active' => true,
        ];
    }
}
