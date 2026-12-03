<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;

class GenerateMonthlyChargeRequest extends FormRequest
{
    /**
     * Normaliza a competência para o primeiro dia do mês — é sempre um
     * mês/ano de referência, nunca um dia arbitrário.
     */
    protected function prepareForValidation(): void
    {
        if ($this->filled('reference_month')) {
            $this->merge([
                'reference_month' => Carbon::parse($this->input('reference_month'))->startOfMonth()->toDateString(),
            ]);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'reference_month' => ['required', 'date'],
        ];
    }
}
