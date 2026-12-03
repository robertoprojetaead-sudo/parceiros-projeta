<?php

namespace App\Services\Billing;

use App\Enums\EnrollmentStatus;
use App\Enums\EnrollmentStatusChangeSource;
use App\Models\Enrollment;
use App\Models\EnrollmentStatusHistory;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Único caminho para mudar o status de uma matrícula: grava a linha de
 * histórico (status anterior e novo, data efetiva, quem registrou, motivo)
 * junto com a mudança, na mesma transação. A data efetiva é o que a cobrança
 * mensal usa para saber quem estava ativo no fechamento da competência.
 */
class EnrollmentStatusChanger
{
    /** Primeira linha do histórico, gravada ao matricular. */
    public function recordInitial(
        Enrollment $enrollment,
        ?int $recordedBy = null,
        EnrollmentStatusChangeSource $source = EnrollmentStatusChangeSource::Manual,
        ?string $reason = null,
    ): EnrollmentStatusHistory {
        return EnrollmentStatusHistory::create([
            'enrollment_id' => $enrollment->id,
            'student_id' => $enrollment->student_id,
            'school_class_id' => $enrollment->school_class_id,
            'from_status' => null,
            'to_status' => $enrollment->status,
            'effective_date' => $enrollment->enrollment_date,
            'recorded_by' => $recordedBy,
            'reason' => $reason,
            'source' => $source,
        ]);
    }

    /**
     * Muda o status e grava o histórico. Status igual ao atual não gera linha.
     */
    public function change(
        Enrollment $enrollment,
        EnrollmentStatus $newStatus,
        CarbonInterface $effectiveDate,
        ?int $recordedBy = null,
        ?string $reason = null,
        EnrollmentStatusChangeSource $source = EnrollmentStatusChangeSource::Manual,
    ): ?EnrollmentStatusHistory {
        if ($enrollment->status === $newStatus) {
            return null;
        }

        return DB::transaction(function () use ($enrollment, $newStatus, $effectiveDate, $recordedBy, $reason, $source): EnrollmentStatusHistory {
            // Matrícula antiga sem histórico: grava antes o estado de origem,
            // para a linha do tempo não perder o período anterior à mudança.
            if (! $enrollment->statusHistories()->exists()) {
                $this->recordInitial($enrollment, null, EnrollmentStatusChangeSource::Backfill);
            }

            $history = EnrollmentStatusHistory::create([
                'enrollment_id' => $enrollment->id,
                'student_id' => $enrollment->student_id,
                'school_class_id' => $enrollment->school_class_id,
                'from_status' => $enrollment->status,
                'to_status' => $newStatus,
                'effective_date' => $effectiveDate->toDateString(),
                'recorded_by' => $recordedBy,
                'reason' => $reason,
                'source' => $source,
            ]);

            $enrollment->update(['status' => $newStatus]);

            return $history;
        });
    }

    /**
     * Ao corrigir a data da matrícula, a linha inicial do histórico
     * acompanha (ela representa a própria entrada na turma).
     */
    public function syncInitialDate(Enrollment $enrollment): void
    {
        $enrollment->statusHistories()
            ->whereNull('from_status')
            ->update(['effective_date' => $enrollment->enrollment_date->toDateString()]);
    }
}
