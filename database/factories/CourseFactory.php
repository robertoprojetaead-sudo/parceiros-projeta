<?php

namespace Database\Factories;

use App\Models\BillingModality;
use App\Models\Course;
use App\Models\CourseType;
use App\Models\Partner;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Course>
 */
class CourseFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'partner_id' => Partner::factory(),
            'course_type_id' => CourseType::factory(),
            'billing_modality_id' => BillingModality::factory(),
            'name' => fake()->words(3, true),
            'workload_hours' => fake()->numberBetween(40, 800),
            'coordinator_name' => fake()->name(),
            'total_value' => fake()->randomFloat(2, 500, 30000),
            'certification_percentage' => fake()->randomFloat(2, 5, 20),
        ];
    }
}
