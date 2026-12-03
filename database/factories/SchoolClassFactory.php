<?php

namespace Database\Factories;

use App\Enums\SchoolClassStatus;
use App\Models\Course;
use App\Models\SchoolClass;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SchoolClass>
 */
class SchoolClassFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $startDate = fake()->dateTimeBetween('-1 year', '+3 months');

        return [
            'course_id' => Course::factory(),
            'name' => 'Turma '.fake()->bothify('T####.#'),
            'code' => fake()->unique()->bothify('??-####'),
            'start_date' => $startDate,
            'expected_end_date' => (clone $startDate)->modify('+6 months'),
            'actual_end_date' => null,
            'duration_months' => null,
            'status' => SchoolClassStatus::Planned,
        ];
    }

    public function inProgress(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => SchoolClassStatus::InProgress,
        ]);
    }

    public function completed(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => SchoolClassStatus::Completed,
            'actual_end_date' => $attributes['expected_end_date'] ?? now(),
        ]);
    }

    public function withDuration(int $months): static
    {
        return $this->state(fn (array $attributes) => [
            'duration_months' => $months,
        ]);
    }
}
