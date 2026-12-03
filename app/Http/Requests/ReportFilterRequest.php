<?php

namespace App\Http\Requests;

use App\Services\Reports\ReportQuery;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Filtros da página de Relatórios e das exportações (CSV e PDF).
 */
class ReportFilterRequest extends FormRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'partner_id' => ['nullable', 'integer', 'exists:partners,id'],
            'course_id' => ['nullable', 'integer', 'exists:courses,id'],
            'from' => ['nullable', 'date_format:Y-m'],
            'to' => ['nullable', 'date_format:Y-m', 'after_or_equal:from'],
            'status' => ['nullable', Rule::in(ReportQuery::STATUSES)],
            'tab' => ['nullable', Rule::in(['classes', 'students'])],
            'format' => ['nullable', Rule::in(['csv', 'pdf'])],
        ];
    }

    /**
     * @return array{partner_id: int|null, course_id: int|null, from: string|null, to: string|null, status: string|null}
     */
    public function filters(): array
    {
        return [
            'partner_id' => $this->validated('partner_id') !== null ? (int) $this->validated('partner_id') : null,
            'course_id' => $this->validated('course_id') !== null ? (int) $this->validated('course_id') : null,
            'from' => $this->validated('from'),
            'to' => $this->validated('to'),
            'status' => $this->validated('status'),
        ];
    }

    public function tab(): string
    {
        return $this->validated('tab') ?? 'classes';
    }
}
