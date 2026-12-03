<?php

namespace App\Http\Requests;

use App\Concerns\CourseValidationRules;
use Illuminate\Foundation\Http\FormRequest;

class UpdateCourseRequest extends FormRequest
{
    use CourseValidationRules;

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return $this->courseRules();
    }
}
