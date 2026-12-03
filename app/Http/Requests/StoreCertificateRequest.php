<?php

namespace App\Http\Requests;

use App\Models\Certificate;
use App\Models\Enrollment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCertificateRequest extends FormRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'enrollment_id' => [
                'required',
                Rule::exists(Enrollment::class, 'id'),
                Rule::unique(Certificate::class),
            ],
        ];
    }
}
