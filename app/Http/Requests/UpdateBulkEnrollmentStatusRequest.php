<?php

namespace App\Http\Requests;

use App\Concerns\EnrollmentValidationRules;
use App\Enums\EnrollmentStatus;
use App\Models\Enrollment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

class UpdateBulkEnrollmentStatusRequest extends FormRequest
{
    use EnrollmentValidationRules;

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'enrollment_ids' => ['required', 'array', 'min:1'],
            'enrollment_ids.*' => ['integer', 'distinct', Rule::exists(Enrollment::class, 'id')],
            'status' => ['required', new Enum(EnrollmentStatus::class)],
            ...$this->statusChangeRules(),
        ];
    }
}
