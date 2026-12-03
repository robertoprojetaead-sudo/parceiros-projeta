<?php

namespace App\Http\Requests;

use App\Concerns\SchoolClassValidationRules;
use Illuminate\Foundation\Http\FormRequest;

class StoreSchoolClassRequest extends FormRequest
{
    use SchoolClassValidationRules;

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return $this->schoolClassRules();
    }
}
