<?php

namespace Database\Factories;

use App\Models\JerseyProduct;
use App\Models\JerseyVariation;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<JerseyVariation>
 */
class JerseyVariationFactory extends Factory
{
    protected $model = JerseyVariation::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'jersey_product_id' => JerseyProduct::factory(),
            'sku' => 'PT-'.strtoupper(Str::random(8)),
            'size' => fake()->randomElement(['S', 'M', 'L', 'XL', 'XXL']),
            'edition' => fake()->randomElement(['Home', 'Away', 'Third', 'Player Issue']),
            'color' => null,
            'price_override' => null,
            'is_active' => true,
        ];
    }
}
