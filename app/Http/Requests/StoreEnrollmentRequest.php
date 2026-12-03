<?php

namespace App\Http\Requests;

use App\Concerns\EnrollmentValidationRules;
use App\Concerns\StudentValidationRules;
use App\Models\SchoolClass;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreEnrollmentRequest extends FormRequest
{
    use EnrollmentValidationRules;
    use StudentValidationRules;

    /**
     * Mesma normalização de StoreStudentRequest/UpdateStudentRequest — aqui
     * o CPF só existe no payload quando `new_student` está marcado, mas o
     * campo já chega mascarado ("123.456.789-01") do StudentFields.vue, e
     * `digits:11` exige dígitos puros.
     */
    protected function prepareForValidation(): void
    {
        if ($this->has('cpf')) {
            $this->merge(['cpf' => preg_replace('/\D/', '', (string) $this->input('cpf'))]);
        }
    }

    /**
     * Quando `new_student` vem marcado, a tela de matrícula está cadastrando
     * o aluno e matriculando em um só passo — valida os campos do aluno no
     * lugar de `student_id` (ver EnrollmentController::store()).
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        if ($this->boolean('new_student')) {
            return [
                ...$this->baseEnrollmentRules(),
                'school_class_id' => ['required', Rule::exists(SchoolClass::class, 'id')],
                ...$this->studentRules(),
            ];
        }

        return $this->enrollmentRules();
    }
}
