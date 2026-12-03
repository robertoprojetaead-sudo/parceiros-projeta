<?php

namespace Database\Factories;

use App\Enums\ChargeType;
use App\Models\BillingModality;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BillingModality>
 */
class BillingModalityFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->words(2, true),
            'charge_type' => fake()->randomElement(ChargeType::cases()),
        ];
    }

    public function single(): static
    {
        return $this->state(fn (array $attributes) => [
            'charge_type' => ChargeType::Single,
        ]);
    }

    public function monthly(): static
    {
        return $this->state(fn (array $attributes) => [
            'charge_type' => ChargeType::Monthly,
        ]);
    }
}
