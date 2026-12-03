<?php

namespace App\Services\Billing;

use App\Enums\EnrollmentStatus;
use App\Models\Enrollment;
use Carbon\CarbonInterface;

/**
 * Status de uma matrícula numa data, pelo histórico. Sem nenhuma linha de
 * histórico (matrícula anterior à Fase 1 ainda sem carga inicial), vale o
 * status atual a partir da data da matrícula.
 */
class EnrollmentStatusTimeline
{
    /** Requer `statusHistories` carregado para não fazer uma consulta por matrícula. */
    public static function statusOn(Enrollment $enrollment, CarbonInterface $date): ?EnrollmentStatus
    {
        $histories = $enrollment->statusHistories;

        if ($histories->isEmpty()) {
            return $enrollment->enrollment_date->lte($date) ? $enrollment->status : null;
        }

        $current = $histories
            ->filter(fn ($history) => $history->effective_date->lte($date))
            ->sortBy([['effective_date', 'asc'], ['id', 'asc']])
            ->last();

        return $current?->to_status;
    }

    /** Ativa ou Concluinte na data: conta para a parcela e recebe o acerto. */
    public static function isBillableOn(Enrollment $enrollment, CarbonInterface $date): bool
    {
        $status = self::statusOn($enrollment, $date);

        return $status === EnrollmentStatus::Active || $status === EnrollmentStatus::Graduating;
    }
}
