<?php

namespace App\Http\Requests;

use App\Concerns\StudentValidationRules;
use App\Models\Student;
use Illuminate\Foundation\Http\FormRequest;

class UpdateStudentRequest extends FormRequest
{
    use StudentValidationRules;

    /**
     * Normalize the CPF to digits only before validating, so "123.456.789-01"
     * and "12345678901" are never treated as different values.
     */
    protected function prepareForValidation(): void
    {
        if ($this->has('cpf')) {
            $this->merge(['cpf' => preg_replace('/\D/', '', (string) $this->input('cpf'))]);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        /** @var Student $student */
        $student = $this->route('student');

        return $this->studentRules($student->id);
    }
}
