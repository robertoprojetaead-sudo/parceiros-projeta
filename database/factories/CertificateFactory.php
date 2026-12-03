<?php

namespace Database\Factories;

use App\Enums\CertificateStatus;
use App\Models\Certificate;
use App\Models\Enrollment;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Certificate>
 */
class CertificateFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'enrollment_id' => Enrollment::factory(),
            'status' => CertificateStatus::Requested,
            'requested_at' => now(),
            'issued_at' => null,
            'requested_by' => User::factory(),
            'file_path' => null,
            'student_name_snapshot' => null,
            'course_name_snapshot' => null,
            'workload_hours_snapshot' => null,
            'coordinator_name_snapshot' => null,
        ];
    }

    public function issued(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => CertificateStatus::Issued,
            'issued_at' => now(),
            'file_path' => 'certificates/'.fake()->uuid().'.pdf',
            'student_name_snapshot' => fake('pt_BR')->name(),
            'course_name_snapshot' => fake()->words(3, true),
            'workload_hours_snapshot' => fake()->numberBetween(40, 800),
            'coordinator_name_snapshot' => fake('pt_BR')->name(),
        ]);
    }

    public function cancelled(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => CertificateStatus::Cancelled,
        ]);
    }
}
