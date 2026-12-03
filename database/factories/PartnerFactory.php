<?php

namespace Database\Factories;

use App\Enums\PartnerStatus;
use App\Models\Partner;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Partner>
 */
class PartnerFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $companyName = fake('pt_BR')->company();

        return [
            'name' => $companyName,
            'company_name' => $companyName,
            'cnpj' => fake('pt_BR')->unique()->cnpj(),
            'email' => fake()->unique()->safeEmail(),
            'phone' => fake('pt_BR')->cellphoneNumber(),
            'notify_email' => fake()->unique()->safeEmail(),
            'description' => fake()->optional()->sentence(),
            'status' => PartnerStatus::Active,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => PartnerStatus::Inactive,
        ]);
    }
}
