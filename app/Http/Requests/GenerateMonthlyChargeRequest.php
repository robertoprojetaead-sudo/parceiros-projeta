<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class GenerateMonthlyChargeRequest extends FormRequest
{
    /**
     * Normaliza a competência para o primeiro dia do mês — é sempre um
     * mês/ano de referência, nunca um dia arbitrário.
     *
     * Aceita "AAAA-MM" (o `<input type="month">`), "AAAA-MM-DD" e "MM/AAAA"
     * (o que se digita no Safari e no Firefox, onde o campo de mês vira texto
     * livre). Qualquer outro texto segue como veio e é barrado pela validação
     * com erro 422 — nunca chega ao Carbon, que lançaria exceção (erro 500).
     */
    protected function prepareForValidation(): void
    {
        $value = $this->input('reference_month');

        if (! is_string($value)) {
            return;
        }

        $normalized = self::normalizeReferenceMonth(trim($value));

        if ($normalized !== null) {
            $this->merge(['reference_month' => $normalized]);
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'reference_month' => ['required', 'date_format:Y-m-d'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'reference_month.required' => 'Informe a competência.',
            'reference_month.date_format' => 'Competência inválida. Use o formato mês/ano, por exemplo 12/2026.',
        ];
    }

    /**
     * Converte a competência digitada em "AAAA-MM-01", ou null se não for um
     * mês/ano válido.
     */
    private static function normalizeReferenceMonth(string $value): ?string
    {
        if (preg_match('/^(\d{4})-(\d{1,2})(?:-\d{1,2})?$/', $value, $matches) === 1) {
            [, $year, $month] = $matches;
        } elseif (preg_match('#^(\d{1,2})/(\d{4})$#', $value, $matches) === 1) {
            [, $month, $year] = $matches;
        } else {
            return null;
        }

        if (! checkdate((int) $month, 1, (int) $year)) {
            return null;
        }

        return sprintf('%04d-%02d-01', (int) $year, (int) $month);
    }
}
