<?php

namespace Database\Factories;

use App\Models\Student;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Student>
 */
class StudentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'full_name' => fake('pt_BR')->name(),
            'birth_date' => fake()->dateTimeBetween('-60 years', '-16 years'),
            'cpf' => fake('pt_BR')->unique()->cpf(),
            'rg' => fake('pt_BR')->rg(),
            'birthplace' => fake('pt_BR')->city(),
            'phone' => fake('pt_BR')->cellphoneNumber(),
            'email' => fake()->unique()->safeEmail(),
            'address_street' => fake('pt_BR')->streetName(),
            'address_number' => fake()->buildingNumber(),
            'address_complement' => fake()->optional()->secondaryAddress(),
            'address_neighborhood' => fake()->words(2, true),
            'address_city' => fake('pt_BR')->city(),
            'address_state' => fake('pt_BR')->stateAbbr(),
            'address_zipcode' => fake('pt_BR')->postcode(),
        ];
    }
}
