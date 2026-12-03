<?php

namespace App\Http\Requests;

use App\Concerns\SchoolClassValidationRules;
use App\Models\SchoolClass;
use Illuminate\Foundation\Http\FormRequest;

class UpdateSchoolClassRequest extends FormRequest
{
    use SchoolClassValidationRules;

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        /** @var SchoolClass $schoolClass */
        $schoolClass = $this->route('schoolClass');

        return $this->schoolClassRules($schoolClass->id);
    }
}
