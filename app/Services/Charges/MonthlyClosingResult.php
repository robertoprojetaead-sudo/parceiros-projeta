<?php

namespace App\Services\Charges;

use App\Models\Charge;
use App\Models\SchoolClass;

/**
 * Resultado do fechamento de uma competência para uma instituição: o boleto
 * consolidado (ou nenhum, se nenhuma turma teve valor) e as turmas que
 * ficaram de fora, com o motivo, para o relatório do Financeiro.
 */
final class MonthlyClosingResult
{
    public const MISSING_DURATION = 'missing_duration';

    public const MISSING_START_DATE = 'missing_start_date';

    public const NO_BILLABLE_ENROLLMENTS = 'no_billable_enrollments';

    public const ALREADY_CLOSED_PER_CLASS = 'already_closed_per_class';

    /**
     * @param  list<array{schoolClass: SchoolClass, reason: string}>  $skipped  turmas que ficaram fora do boleto
     * @param  list<array{schoolClass: SchoolClass, reason: string}>  $warnings  turmas que entraram, mas com algo a corrigir
     */
    public function __construct(
        public readonly ?Charge $charge,
        public readonly array $skipped,
        public readonly array $warnings = [],
    ) {}

    public function skipReasonFor(SchoolClass $schoolClass): ?string
    {
        foreach ($this->skipped as $item) {
            if ($item['schoolClass']->is($schoolClass)) {
                return $item['reason'];
            }
        }

        return null;
    }

    public static function describe(string $reason): string
    {
        return match ($reason) {
            self::MISSING_DURATION => 'Turma sem duração (em meses) configurada.',
            self::MISSING_START_DATE => 'Turma sem data de início: a parcela foi cobrada, mas o acerto final não pode ser calculado. Preencha a data de início.',
            self::NO_BILLABLE_ENROLLMENTS => 'Nenhuma matrícula ativa ou concluinte no fechamento.',
            self::ALREADY_CLOSED_PER_CLASS => 'Competência já fechada por turma (cobrança antiga).',
            default => $reason,
        };
    }
}
