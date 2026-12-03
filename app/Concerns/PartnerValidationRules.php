<?php

namespace App\Concerns;

use App\Enums\PartnerStatus;
use App\Models\Partner;
use App\Models\Segment;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Enum;

trait PartnerValidationRules
{
    /**
     * Get the validation rules used to validate a partner.
     *
     * @return array<string, array<int, ValidationRule|Enum|array<mixed>|string>>
     */
    protected function partnerRules(?int $partnerId = null): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'company_name' => ['required', 'string', 'max:255'],
            'cnpj' => $this->cnpjRules($partnerId),
            'email' => ['required', 'string', 'email', 'max:255'],
            'phone' => ['required', 'string', 'max:255'],
            'notify_email' => ['required', 'string', 'email', 'max:255'],
            'description' => ['nullable', 'string'],
            'status' => ['required', new Enum(PartnerStatus::class)],
            'segment_ids' => ['required', 'array', 'min:1'],
            'segment_ids.*' => ['integer', Rule::exists(Segment::class, 'id')],
        ];
    }

    /**
     * Get the validation rules used to validate a partner's CNPJ.
     *
     * @return array<int, ValidationRule|array<mixed>|string>
     */
    protected function cnpjRules(?int $partnerId = null): array
    {
        return [
            'required',
            'digits:14',
            $partnerId === null
                ? Rule::unique(Partner::class)
                : Rule::unique(Partner::class)->ignore($partnerId),
        ];
    }
}
