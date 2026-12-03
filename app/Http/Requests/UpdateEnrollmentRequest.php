<?php

namespace App\Http\Requests;

use App\Concerns\EnrollmentValidationRules;
use App\Models\Enrollment;
use Illuminate\Foundation\Http\FormRequest;

class UpdateEnrollmentRequest extends FormRequest
{
    use EnrollmentValidationRules;

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        /** @var Enrollment $enrollment */
        $enrollment = $this->route('enrollment');

        return [
            ...$this->enrollmentRules($enrollment->id),
            ...$this->statusChangeRules(),
        ];
    }
}
