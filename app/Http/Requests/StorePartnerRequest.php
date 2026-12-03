<?php

namespace App\Http\Requests;

use App\Concerns\PartnerValidationRules;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Enum;

class StorePartnerRequest extends FormRequest
{
    use PartnerValidationRules;

    /**
     * Normalize the CNPJ to digits only before validating, so "12.345.678/0001-95"
     * and "12345678000195" are never treated as different values.
     */
    protected function prepareForValidation(): void
    {
        if ($this->has('cnpj')) {
            $this->merge(['cnpj' => preg_replace('/\D/', '', (string) $this->input('cnpj'))]);
        }
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|Enum|array<mixed>|string>
     */
    public function rules(): array
    {
        return $this->partnerRules();
    }
}
