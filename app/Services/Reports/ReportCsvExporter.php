<?php

namespace App\Services\Reports;

use Illuminate\Support\Collection;
use RuntimeException;

/**
 * CSV da página de Relatórios, no formato que o Excel em português abre
 * direto: separador ";", vírgula decimal e BOM UTF-8 para os acentos.
 */
class ReportCsvExporter
{
    /**
     * @param  Collection<int, non-empty-array<string, mixed>>  $rows
     * @return resource
     */
    public function write(string $tab, Collection $rows)
    {
        $handle = fopen('php://temp', 'r+');

        if ($handle === false) {
            throw new RuntimeException('Não foi possível gerar o CSV.');
        }
        fwrite($handle, "\xEF\xBB\xBF");

        $columns = $tab === 'students' ? $this->studentColumns() : $this->classColumns();
        fputcsv($handle, array_keys($columns), ';', '"', '');

        foreach ($rows as $row) {
            fputcsv($handle, array_map(fn (callable $value) => $value($row), array_values($columns)), ';', '"', '');
        }

        rewind($handle);

        return $handle;
    }

    /**
     * @return array<string, callable(array<string, mixed>): (string|int|null)>
     */
    private function classColumns(): array
    {
        return [
            'Competência' => fn (array $row) => $row['competence'],
            'Instituição' => fn (array $row) => $row['partner'],
            'Curso' => fn (array $row) => $row['course'],
            'Turma' => fn (array $row) => $row['school_class'],
            'Tipo' => fn (array $row) => $row['type'],
            'Mês da turma' => fn (array $row) => $row['month'],
            'Valor por aluno' => fn (array $row) => $this->money($row['per_student_cents']),
            'Ativos' => fn (array $row) => $row['active_count'],
            'Entradas' => fn (array $row) => $row['entries_count'],
            'Saídas' => fn (array $row) => $row['exits_count'],
            'Trancados' => fn (array $row) => $row['on_hold_exits_count'],
            'Parcela' => fn (array $row) => $this->money($row['installment_cents']),
            'Acerto' => fn (array $row) => $this->money($row['settlement_cents']),
            'Total' => fn (array $row) => $this->money($row['amount_cents']),
            'Situação' => fn (array $row) => $row['status_label'],
            'Vencimento' => fn (array $row) => $row['due_date'],
            'Cobrança' => fn (array $row) => $row['charge_id'],
        ];
    }

    /**
     * @return array<string, callable(array<string, mixed>): (string|int|null)>
     */
    private function studentColumns(): array
    {
        return [
            'Competência' => fn (array $row) => $row['competence'],
            'Instituição' => fn (array $row) => $row['partner'],
            'Curso' => fn (array $row) => $row['course'],
            'Turma' => fn (array $row) => $row['school_class'],
            'Aluno' => fn (array $row) => $row['student'],
            'Valor por aluno' => fn (array $row) => $this->money($row['per_student_cents']),
            'Esta cobrança' => fn (array $row) => $this->money($row['amount_cents']),
            'Acerto' => fn (array $row) => $this->money($row['settlement_cents']),
            'Pago (total)' => fn (array $row) => $this->money($row['paid_cents']),
            'Saldo' => fn (array $row) => $this->money($row['balance_cents']),
            'Situação da cobrança' => fn (array $row) => $row['status_label'],
            'Cobrança' => fn (array $row) => $row['charge_id'],
        ];
    }

    private function money(?int $cents): ?string
    {
        return $cents === null ? null : number_format($cents / 100, 2, ',', '');
    }
}
