<?php

namespace Database\Factories;

use App\Enums\BusinessCode;
use App\Models\Business;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Business>
 */
class BusinessFactory extends Factory
{
    protected $model = Business::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => BusinessCode::LickAndBite,
            'name' => fake()->company(),
            'tagline' => fake()->sentence(),
            'logo_path' => null,
            'allow_paystack' => true,
            'allow_pay_on_delivery' => false,
            'allow_pay_on_pickup' => false,
            'offline_confirmation_deadline_hours' => 24,
            'settings' => [],
            'is_active' => true,
        ];
    }
}
