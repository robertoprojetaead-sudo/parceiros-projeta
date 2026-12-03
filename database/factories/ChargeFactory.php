<?php

namespace Database\Factories;

use App\Enums\ChargeAsaasStatus;
use App\Enums\ChargeType;
use App\Models\Charge;
use App\Models\Course;
use App\Models\Partner;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Charge>
 */
class ChargeFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $baseValue = fake()->randomFloat(2, 100, 30000);
        $percentage = fake()->randomFloat(2, 5, 20);

        return [
            'partner_id' => Partner::factory(),
            'course_id' => Course::factory(),
            'school_class_id' => null,
            'type' => ChargeType::Single,
            'reference_month' => null,
            'base_value' => $baseValue,
            'applied_percentage' => $percentage,
            'charged_value' => round($baseValue * $percentage / 100, 2),
            'due_date' => fake()->dateTimeBetween('now', '+30 days'),
            'asaas_charge_id' => null,
            'asaas_status' => ChargeAsaasStatus::Pending,
            'created_by' => User::factory(),
        ];
    }

    public function monthly(): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => ChargeType::Monthly,
            'reference_month' => now()->startOfMonth(),
        ]);
    }

    public function paid(): static
    {
        return $this->state(fn (array $attributes) => [
            'asaas_status' => ChargeAsaasStatus::Paid,
            'asaas_charge_id' => 'pay_'.fake()->bothify('##########'),
        ]);
    }

    public function overdue(): static
    {
        return $this->state(fn (array $attributes) => [
            'asaas_status' => ChargeAsaasStatus::Overdue,
            'asaas_charge_id' => 'pay_'.fake()->bothify('##########'),
        ]);
    }

    public function cancelled(): static
    {
        return $this->state(fn (array $attributes) => [
            'asaas_status' => ChargeAsaasStatus::Cancelled,
        ]);
    }
}
