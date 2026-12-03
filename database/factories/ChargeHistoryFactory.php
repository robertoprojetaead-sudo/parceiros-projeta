<?php

namespace Database\Factories;

use App\Enums\ChargeHistoryAction;
use App\Models\Charge;
use App\Models\ChargeHistory;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ChargeHistory>
 */
class ChargeHistoryFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'charge_id' => Charge::factory(),
            'user_id' => User::factory(),
            'action' => ChargeHistoryAction::Edited,
            'previous_charged_value' => fake()->randomFloat(2, 100, 30000),
            'previous_due_date' => fake()->dateTimeBetween('-30 days', 'now'),
            'note' => fake()->optional()->sentence(),
        ];
    }

    public function cancelled(): static
    {
        return $this->state(fn (array $attributes) => [
            'action' => ChargeHistoryAction::Cancelled,
        ]);
    }
}
