<?php

namespace Database\Factories;

use App\Enums\EnrollmentStatus;
use App\Models\Enrollment;
use App\Models\SchoolClass;
use App\Models\Student;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Enrollment>
 */
class EnrollmentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'student_id' => Student::factory(),
            'school_class_id' => SchoolClass::factory(),
            'enrollment_date' => fake()->dateTimeBetween('-1 year', 'now'),
            'payment_method' => fake()->randomElement(['boleto', 'pix', 'cartão']),
            'status' => EnrollmentStatus::Active,
        ];
    }

    public function graduating(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => EnrollmentStatus::Graduating,
        ]);
    }

    public function droppedOut(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => EnrollmentStatus::DroppedOut,
        ]);
    }
}
