<?php

namespace App\Concerns;

use App\Models\Partner;
use Illuminate\Validation\Rule;

trait CourseValidationRules
{
    /**
     * Get the validation rules used to validate a course.
     *
     * @return array<string, array<int, mixed>>
     */
    protected function courseRules(): array
    {
        return [
            'partner_id' => ['required', Rule::exists(Partner::class, 'id')],
            'course_type_id' => ['required', 'exists:course_types,id'],
            'billing_modality_id' => ['required', 'exists:billing_modalities,id'],
            'name' => ['required', 'string', 'max:255'],
            'workload_hours' => ['required', 'integer', 'min:1'],
            'coordinator_name' => ['nullable', 'string', 'max:255'],
            'total_value' => ['required', 'numeric', 'min:0'],
            'certification_percentage' => ['required', 'numeric', 'min:0', 'max:100'],
        ];
    }
}
