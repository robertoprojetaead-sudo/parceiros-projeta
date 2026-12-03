<?php

namespace App\Concerns;

use App\Enums\SchoolClassStatus;
use App\Models\Course;
use App\Models\SchoolClass;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

trait SchoolClassValidationRules
{
    /**
     * Get the validation rules used to validate a school class.
     *
     * @return array<string, array<int, mixed>>
     */
    protected function schoolClassRules(?int $schoolClassId = null): array
    {
        return [
            'course_id' => ['required', Rule::exists(Course::class, 'id')],
            'name' => ['required', 'string', 'max:255'],
            'code' => [
                'nullable',
                'string',
                'max:255',
                $schoolClassId === null
                    ? Rule::unique(SchoolClass::class)
                    : Rule::unique(SchoolClass::class)->ignore($schoolClassId),
            ],
            'start_date' => ['nullable', 'date'],
            'expected_end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'actual_end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'duration_months' => ['nullable', 'integer', 'min:1', 'max:120'],
            'status' => ['required', new Enum(SchoolClassStatus::class)],
        ];
    }
}
