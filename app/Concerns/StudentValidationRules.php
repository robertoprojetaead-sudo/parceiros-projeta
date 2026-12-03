<?php

namespace App\Concerns;

use App\Rules\UniqueCpf;

trait StudentValidationRules
{
    /**
     * Get the validation rules used to validate a student.
     *
     * @return array<string, array<int, mixed>>
     */
    protected function studentRules(?int $studentId = null): array
    {
        return [
            'full_name' => ['required', 'string', 'max:255'],
            'birth_date' => ['nullable', 'date'],
            'cpf' => $this->cpfRules($studentId),
            'rg' => ['nullable', 'string', 'max:255'],
            'birthplace' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:255'],
            'email' => ['nullable', 'string', 'email', 'max:255'],
            'address_street' => ['nullable', 'string', 'max:255'],
            'address_number' => ['nullable', 'string', 'max:255'],
            'address_complement' => ['nullable', 'string', 'max:255'],
            'address_neighborhood' => ['nullable', 'string', 'max:255'],
            'address_city' => ['nullable', 'string', 'max:255'],
            'address_state' => ['nullable', 'string', 'max:2'],
            'address_zipcode' => ['nullable', 'string', 'max:9'],
        ];
    }

    /**
     * Get the validation rules used to validate a student's CPF.
     *
     * @return array<int, mixed>
     */
    protected function cpfRules(?int $studentId = null): array
    {
        return [
            'required',
            'digits:11',
            new UniqueCpf($studentId),
        ];
    }
}
