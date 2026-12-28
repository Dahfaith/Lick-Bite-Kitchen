<?php

namespace Database\Factories;

use App\Models\Branch;
use App\Models\CustomerAddress;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CustomerAddress>
 */
class CustomerAddressFactory extends Factory
{
    protected $model = CustomerAddress::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'branch_id' => null,
            'label' => fake()->randomElement(['Home', 'Office', 'Hostel']),
            'recipient_name' => fake()->name(),
            'phone' => '080'.fake()->numerify('########'),
            'address_line' => fake()->streetAddress(),
            'landmark' => 'Near '.fake()->streetName(),
            'city' => fake()->randomElement(['Osogbo', 'Ilesha']),
            'state' => 'Osun',
            'latitude' => null,
            'longitude' => null,
            'is_default' => false,
        ];
    }

    public function default(): static
    {
        return $this->state(fn (): array => ['is_default' => true]);
    }

    public function forBranch(Branch $branch): static
    {
        return $this->state(fn (): array => [
            'branch_id' => $branch->id,
            'city' => $branch->city,
            'state' => $branch->state,
        ]);
    }
}
