<?php

namespace App\Services\Reports;

use App\Enums\ChargeAsaasStatus;
use App\Enums\ChargeItemMovementType;
use App\Enums\ChargeType;
use App\Models\Charge;
use App\Models\ChargeItem;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\SchoolClass;
use App\Services\Billing\BillingCalculator;
use App\Services\Billing\EnrollmentStatusTimeline;
use App\Services\Billing\Money;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Monta os dados do relatório de uma cobrança (PDF anexado ao e-mail do
 * boleto e baixado na tela da cobrança): por curso, turma e aluno.
 *
 * Usa o que foi gravado no fechamento (linhas por turma, valor de cada aluno
 * em charge_enrollment e quem entrou/saiu em charge_item_movements), não o
 * estado atual das matrículas, para que o relatório reenviado depois mostre
 * o mesmo que o original. Cobranças antigas, sem linhas por turma, são
 * agrupadas pela turma das matrículas.
 *
 * Valores em centavos (int). Por aluno: valor por aluno (valor do curso ×
 * percentual), valor desta cobrança, cobrado até esta cobrança, pago e saldo
 * (valor por aluno − pago, o mesmo saldo da trava do certificado). Só nome
 * do aluno, sem CPF: o relatório vai por e-mail.
 */
class ChargeReportBuilder
{
    /**
     * @return array<string, mixed>
     */
    public function build(Charge $charge): array
    {
        $charge->loadMissing([
            'partner',
            'course',
            'schoolClass',
            'items.course',
            'items.schoolClass',
            'items.movements.enrollment.student',
            'enrollments.student',
            'enrollments.schoolClass.course',
            'enrollments.statusHistories',
        ]);

        $closingDate = $charge->reference_month?->copy()->endOfMonth();
        $pivots = $this->pivotRows($charge);
        $enrollmentIds = array_values(array_unique([
            ...array_keys($pivots),
            ...$charge->items->flatMap(fn (ChargeItem $item) => $item->movements->map(fn ($movement): int => $movement->enrollment_id))->all(),
        ]));
        $billed = $this->billedFractions($enrollmentIds, $charge->id);
        $paid = $this->paidFractions($enrollmentIds);

        $classes = $charge->items->isNotEmpty()
            ? $charge->items->map(fn (ChargeItem $item) => $this->classFromItem($charge, $item, $pivots, $billed, $paid, $closingDate))
            : $this->classesFromEnrollments($charge, $pivots, $billed, $paid, $closingDate);

        $courses = $classes->groupBy('course_id')->map(function (Collection $rows): array {
            $first = $rows->first();

            return [
                'course_id' => $first['course_id'],
                'course' => $first['course'],
                'amount_cents' => $rows->sum('amount_cents'),
                'classes' => $rows->map(fn (array $row) => collect($row)->except(['course_id', 'course'])->all())->values()->all(),
            ];
        })->sortBy('course')->values()->all();

        return [
            'charge_id' => $charge->id,
            'partner' => $charge->partner->name,
            'partner_document' => $charge->partner->cnpj,
            'reference_month' => $charge->reference_month?->format('m/Y'),
            'due_date' => $charge->due_date?->format('d/m/Y'),
            'status' => $charge->isAwaitingRelease() ? 'Retido (aguardando confirmação)' : $charge->asaas_status->label(),
            'total_cents' => Money::toCents($charge->charged_value),
            'installment_cents' => $classes->sum('installment_cents'),
            'settlement_cents' => $classes->sum('settlement_cents'),
            'boleto_url' => $charge->boleto_url,
            'has_movements' => $charge->items->isEmpty() ? $charge->type === ChargeType::Single : $charge->items->every(fn (ChargeItem $item) => $item->movements->isNotEmpty() || ($item->entries_count + $item->exits_count) === 0),
            'courses' => $courses,
            'students' => $this->studentSummary($classes),
            'generated_at' => now()->format('d/m/Y H:i'),
        ];
    }

    /**
     * @param  array<int, array{charge_item_id: int|null, amount: string, settlement_amount: string}>  $pivots
     * @param  array<int, int>  $billed
     * @param  array<int, int>  $paid
     * @return non-empty-array<string, mixed>
     */
    private function classFromItem(Charge $charge, ChargeItem $item, array $pivots, array $billed, array $paid, ?CarbonInterface $closingDate): array
    {
        $perStudentCents = Money::toCents($item->per_student_value);
        $movements = $item->movements->keyBy('enrollment_id');

        $students = $charge->enrollments
            ->filter(fn (Enrollment $enrollment) => ($pivots[$enrollment->id]['charge_item_id'] ?? null) === $item->id)
            ->map(fn (Enrollment $enrollment) => $this->studentRow(
                $enrollment,
                $movements->get($enrollment->id)?->movement,
                $movements->get($enrollment->id)?->status_at_close?->label() ?? $this->statusAt($enrollment, $closingDate),
                $pivots[$enrollment->id]['amount'],
                $pivots[$enrollment->id]['settlement_amount'],
                $perStudentCents,
                $billed,
                $paid,
            ));

        $exits = $item->movements
            ->filter(fn ($movement) => $movement->movement === ChargeItemMovementType::Exit)
            ->map(fn ($movement) => $this->studentRow(
                $movement->enrollment,
                ChargeItemMovementType::Exit,
                $movement->status_at_close?->label() ?? '—',
                '0',
                '0',
                $perStudentCents,
                $billed,
                $paid,
            ));

        return [
            'course_id' => $item->course_id,
            'course' => $item->course->name,
            'school_class_id' => $item->school_class_id,
            'school_class' => $item->schoolClass->name,
            'month_index' => $item->month_index ?: null,
            'duration_months' => $item->duration_months,
            'is_final' => $item->is_final,
            'course_value_cents' => Money::toCents($item->course_total_value),
            'percentage' => (string) $item->applied_percentage,
            'per_student_cents' => $perStudentCents,
            'active_count' => $item->active_count,
            'entries_count' => $item->entries_count,
            'exits_count' => $item->exits_count,
            'on_hold_exits_count' => $item->on_hold_exits_count,
            'installment_cents' => Money::toCents($item->installment_amount),
            'settlement_cents' => Money::toCents($item->settlement_amount),
            'amount_cents' => Money::toCents($item->amount),
            'students' => $students->concat($exits)->sortBy('name')->values()->all(),
        ];
    }

    /**
     * Cobrança sem linhas por turma (à vista, lote ou mensal antiga).
     *
     * @param  array<int, array{charge_item_id: int|null, amount: string, settlement_amount: string}>  $pivots
     * @param  array<int, int>  $billed
     * @param  array<int, int>  $paid
     * @return Collection<int, non-empty-array<string, mixed>>
     */
    private function classesFromEnrollments(Charge $charge, array $pivots, array $billed, array $paid, ?CarbonInterface $closingDate): Collection
    {
        $enrollments = $charge->enrollments;

        if ($enrollments->isEmpty() && $charge->schoolClass && $charge->course) {
            return collect([$this->emptyClass($charge->course, $charge->schoolClass, Money::toCents($charge->charged_value))]);
        }

        return $enrollments->groupBy('school_class_id')->map(function (Collection $group) use ($pivots, $billed, $paid, $closingDate): array {
            /** @var Enrollment $first */
            $first = $group->first();
            $schoolClass = $first->schoolClass;
            $course = $schoolClass->course;
            $perStudentCents = BillingCalculator::amountPerStudent(Money::toCents($course->total_value), $course->certification_percentage);

            $students = $group->map(fn (Enrollment $enrollment) => $this->studentRow(
                $enrollment,
                null,
                $this->statusAt($enrollment, $closingDate),
                $pivots[$enrollment->id]['amount'] ?? '0',
                $pivots[$enrollment->id]['settlement_amount'] ?? '0',
                $perStudentCents,
                $billed,
                $paid,
            ))->sortBy('name')->values();

            $amountCents = $students->sum('amount_cents');
            $settlementCents = $students->sum('settlement_cents');

            return [
                ...$this->emptyClass($course, $schoolClass, $amountCents),
                'per_student_cents' => $perStudentCents,
                'active_count' => $group->count(),
                'installment_cents' => $amountCents - $settlementCents,
                'settlement_cents' => $settlementCents,
                'students' => $students->all(),
            ];
        })->values();
    }

    /**
     * @return non-empty-array<string, mixed>
     */
    private function emptyClass(Course $course, SchoolClass $schoolClass, int $amountCents): array
    {
        return [
            'course_id' => $course->id,
            'course' => $course->name,
            'school_class_id' => $schoolClass->id,
            'school_class' => $schoolClass->name,
            'month_index' => null,
            'duration_months' => $schoolClass->duration_months,
            'is_final' => false,
            'course_value_cents' => Money::toCents($course->total_value),
            'percentage' => (string) $course->certification_percentage,
            'per_student_cents' => BillingCalculator::amountPerStudent(Money::toCents($course->total_value), $course->certification_percentage),
            'active_count' => 0,
            'entries_count' => null,
            'exits_count' => null,
            'on_hold_exits_count' => null,
            'installment_cents' => $amountCents,
            'settlement_cents' => 0,
            'amount_cents' => $amountCents,
            'students' => [],
        ];
    }

    /**
     * @param  array<int, int>  $billed
     * @param  array<int, int>  $paid
     * @return array<string, mixed>
     */
    private function studentRow(Enrollment $enrollment, ?ChargeItemMovementType $movement, string $status, string $amount, string $settlement, int $perStudentCents, array $billed, array $paid): array
    {
        $paidFractions = $paid[$enrollment->id] ?? 0;
        $balanceFractions = BillingCalculator::openBalance($perStudentCents, $paidFractions);

        return [
            'enrollment_id' => $enrollment->id,
            'student_id' => $enrollment->student_id,
            'name' => $enrollment->student->full_name,
            'status' => $status,
            'movement' => $movement?->label(),
            'amount_cents' => $this->fractionsToCents(Money::decimalToFractions($amount)),
            'settlement_cents' => $this->fractionsToCents(Money::decimalToFractions($settlement)),
            'billed_cents' => $this->fractionsToCents($billed[$enrollment->id] ?? 0),
            'paid_cents' => $this->fractionsToCents($paidFractions),
            'balance_cents' => $this->fractionsToCents($balanceFractions),
        ];
    }

    /**
     * Cada aluno uma vez, com todos os cursos dele nesta cobrança (um
     * aluno pode estar em mais de um curso da instituição).
     *
     * @param  Collection<int, non-empty-array<string, mixed>>  $classes
     * @return array<int, array<string, mixed>>
     */
    private function studentSummary(Collection $classes): array
    {
        return $classes
            ->flatMap(fn (array $class): array => array_map(fn (array $student): array => [...$student, 'course' => $class['course']], $class['students']))
            ->groupBy('student_id')
            ->map(fn (Collection $rows) => [
                'student_id' => $rows->first()['student_id'],
                'name' => $rows->first()['name'],
                'courses' => $rows->pluck('course')->unique()->sort()->values()->all(),
                'amount_cents' => $rows->sum('amount_cents'),
                'balance_cents' => $rows->sum('balance_cents'),
            ])
            ->sortBy('name')
            ->values()
            ->all();
    }

    /**
     * Parte de cada aluno nesta cobrança (charge_enrollment), por matrícula.
     *
     * @return array<int, array{charge_item_id: int|null, amount: string, settlement_amount: string}>
     */
    private function pivotRows(Charge $charge): array
    {
        $rows = [];

        foreach (DB::table('charge_enrollment')->where('charge_id', $charge->id)->get(['enrollment_id', 'charge_item_id', 'amount', 'settlement_amount']) as $row) {
            $rows[(int) $row->enrollment_id] = [
                'charge_item_id' => $row->charge_item_id !== null ? (int) $row->charge_item_id : null,
                'amount' => (string) ($row->amount ?? '0'),
                'settlement_amount' => (string) ($row->settlement_amount ?? '0'),
            ];
        }

        return $rows;
    }

    private function statusAt(Enrollment $enrollment, ?CarbonInterface $closingDate): string
    {
        $status = $closingDate ? EnrollmentStatusTimeline::statusOn($enrollment, $closingDate) : $enrollment->status;

        return $status?->label() ?? '—';
    }

    /**
     * Cobrado de cada aluno até esta cobrança (inclusive), em cobranças não canceladas.
     *
     * @param  array<int, int>  $enrollmentIds
     * @return array<int, int>
     */
    private function billedFractions(array $enrollmentIds, int $upToChargeId): array
    {
        return $this->sumByEnrollment($enrollmentIds, fn ($query) => $query
            ->where('charges.asaas_status', '!=', ChargeAsaasStatus::Cancelled->value)
            ->where('charges.id', '<=', $upToChargeId));
    }

    /**
     * @param  array<int, int>  $enrollmentIds
     * @return array<int, int>
     */
    private function paidFractions(array $enrollmentIds): array
    {
        return $this->sumByEnrollment($enrollmentIds, fn ($query) => $query
            ->where('charges.asaas_status', ChargeAsaasStatus::Paid->value));
    }

    /**
     * @param  array<int, int>  $enrollmentIds
     * @return array<int, int>
     */
    private function sumByEnrollment(array $enrollmentIds, callable $scope): array
    {
        $sums = [];

        $query = DB::table('charge_enrollment')
            ->join('charges', 'charges.id', '=', 'charge_enrollment.charge_id')
            ->whereIn('charge_enrollment.enrollment_id', $enrollmentIds)
            ->whereNotNull('charge_enrollment.amount');

        $scope($query);

        foreach ($query->get(['charge_enrollment.enrollment_id', 'charge_enrollment.amount']) as $row) {
            $sums[(int) $row->enrollment_id] = ($sums[(int) $row->enrollment_id] ?? 0) + Money::decimalToFractions((string) $row->amount);
        }

        return $sums;
    }

    private function fractionsToCents(int $fractions): int
    {
        return Money::divRound($fractions, Money::FRACTIONS_PER_CENT);
    }
}
