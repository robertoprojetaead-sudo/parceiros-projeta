<?php

namespace App\Concerns;

use App\Enums\EnrollmentStatus;
use App\Models\Enrollment;
use App\Models\SchoolClass;
use App\Models\Student;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

trait EnrollmentValidationRules
{
    /**
     * Get the validation rules used to validate an enrollment.
     *
     * @return array<string, array<int, mixed>>
     */
    protected function enrollmentRules(?int $enrollmentId = null): array
    {
        return [
            ...$this->baseEnrollmentRules(),
            'student_id' => ['required', Rule::exists(Student::class, 'id')],
            'school_class_id' => [
                'required',
                Rule::exists(SchoolClass::class, 'id'),
                Rule::unique(Enrollment::class)
                    ->where(fn ($query) => $query->where('student_id', $this->input('student_id')))
                    ->ignore($enrollmentId),
            ],
        ];
    }

    /**
     * Campos da matrícula em si, sem `student_id` — usado tanto para
     * matricular um aluno já cadastrado quanto, em conjunto com
     * `StudentValidationRules`, para cadastrar e matricular em um só passo.
     *
     * @return array<string, array<int, mixed>>
     */
    protected function baseEnrollmentRules(): array
    {
        return [
            'enrollment_date' => ['required', 'date'],
            'payment_method' => ['nullable', 'string', 'max:255'],
            'status' => ['required', new Enum(EnrollmentStatus::class)],
        ];
    }

    /**
     * Data efetiva e motivo de uma mudança de status — gravados no histórico
     * da matrícula. A data vale para a cobrança mensal (quem estava ativo no
     * fechamento da competência); sem data, vale hoje.
     *
     * @return array<string, array<int, mixed>>
     */
    protected function statusChangeRules(): array
    {
        return [
            'status_effective_date' => ['nullable', 'date'],
            'status_reason' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
