<?php

namespace App\Services\Reports;

use App\Enums\ChargeAsaasStatus;
use App\Enums\ChargeType;
use App\Models\Charge;
use App\Models\ChargeItem;
use App\Models\Enrollment;
use App\Services\Billing\BillingCalculator;
use App\Services\Billing\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Dados da página de Relatórios: cobranças não canceladas filtradas por
 * instituição, curso, competência e situação, em duas visões — uma linha
 * por turma (memória do cálculo) ou uma linha por aluno. Cobranças únicas
 * entram pela competência do mês em que foram geradas.
 *
 * Valores em centavos. As exportações (CSV e PDF) usam exatamente as mesmas
 * linhas da tela.
 *
 * @phpstan-type Filters array{partner_id: int|null, course_id: int|null, from: string|null, to: string|null, status: string|null}
 */
class ReportQuery
{
    public const STATUSES = ['paid', 'open', 'held'];

    /** Teto de cobranças por consulta, para a página e as exportações não travarem. */
    public const MAX_CHARGES = 3000;

    /**
     * @param  Filters  $filters
     * @return EloquentCollection<int, Charge>
     */
    public function charges(array $filters): EloquentCollection
    {
        return $this->baseQuery($filters)
            ->with(['partner:id,name', 'course:id,name,total_value,certification_percentage', 'schoolClass:id,name,duration_months', 'items.course:id,name', 'items.schoolClass:id,name'])
            ->orderByRaw('COALESCE(charges.reference_month, CAST(charges.created_at AS DATE)) DESC')
            ->orderBy('charges.id')
            ->limit(self::MAX_CHARGES)
            ->get();
    }

    /**
     * Uma linha por turma em cada cobrança.
     *
     * @param  Filters  $filters
     * @param  EloquentCollection<int, Charge>|null  $charges
     * @return Collection<int, non-empty-array<string, mixed>>
     */
    public function classRows(array $filters, ?EloquentCollection $charges = null): Collection
    {
        $charges ??= $this->charges($filters);
        $charges->loadMissing('enrollments');

        return $charges->flatMap(function (Charge $charge) use ($filters): array {
            $base = $this->chargeColumns($charge);

            if ($charge->items->isNotEmpty()) {
                return $charge->items
                    ->filter(fn (ChargeItem $item) => $filters['course_id'] === null || $item->course_id === $filters['course_id'])
                    ->map(fn (ChargeItem $item) => [
                        ...$base,
                        'course' => $item->course->name,
                        'school_class' => $item->schoolClass->name,
                        'month' => $item->month_index ? "{$item->month_index}/{$item->duration_months}" : null,
                        'is_final' => $item->is_final,
                        'per_student_cents' => Money::toCents($item->per_student_value),
                        'active_count' => $item->active_count,
                        'entries_count' => $item->entries_count,
                        'exits_count' => $item->exits_count,
                        'on_hold_exits_count' => $item->on_hold_exits_count,
                        'installment_cents' => Money::toCents($item->installment_amount),
                        'settlement_cents' => Money::toCents($item->settlement_amount),
                        'amount_cents' => Money::toCents($item->amount),
                    ])->values()->all();
            }

            $amountCents = Money::toCents($charge->charged_value);
            $settlementCents = Money::toCents($charge->settlement_amount);

            return [[
                ...$base,
                'course' => $charge->course !== null ? $charge->course->name : '—',
                'school_class' => $charge->schoolClass !== null ? $charge->schoolClass->name : '—',
                'month' => null,
                'is_final' => false,
                'per_student_cents' => $charge->course ? BillingCalculator::amountPerStudent(Money::toCents($charge->course->total_value), $charge->course->certification_percentage) : null,
                'active_count' => $charge->active_count ?? $charge->enrollments->count(),
                'entries_count' => null,
                'exits_count' => null,
                'on_hold_exits_count' => null,
                'installment_cents' => $amountCents - $settlementCents,
                'settlement_cents' => $settlementCents,
                'amount_cents' => $amountCents,
            ]];
        })->values();
    }

    /**
     * Uma linha por aluno em cada cobrança, com o saldo atual dele
     * (valor por aluno − pago, o mesmo da trava do certificado).
     *
     * @param  Filters  $filters
     * @param  EloquentCollection<int, Charge>|null  $charges
     * @return Collection<int, non-empty-array<string, mixed>>
     */
    public function studentRows(array $filters, ?EloquentCollection $charges = null): Collection
    {
        $charges ??= $this->charges($filters);
        $charges->loadMissing('enrollments.student:id,full_name', 'enrollments.schoolClass:id,name,course_id', 'enrollments.schoolClass.course:id,name,total_value,certification_percentage');

        $pivots = $this->pivotRows($charges->modelKeys());
        $paid = $this->paidFractions(array_values(array_unique(array_merge([], ...array_map('array_keys', array_values($pivots))))));

        return $charges->flatMap(function (Charge $charge) use ($filters, $paid, $pivots): array {
            $base = $this->chargeColumns($charge);
            $perStudentByItem = $charge->items->mapWithKeys(fn (ChargeItem $item) => [$item->id => Money::toCents($item->per_student_value)]);

            return $charge->enrollments
                ->filter(fn (Enrollment $enrollment) => $filters['course_id'] === null || $enrollment->schoolClass->course_id === $filters['course_id'])
                ->map(function (Enrollment $enrollment) use ($base, $perStudentByItem, $paid, $pivots, $charge): array {
                    $pivot = $pivots[$charge->id][$enrollment->id] ?? ['charge_item_id' => null, 'amount' => '0', 'settlement_amount' => '0'];
                    $course = $enrollment->schoolClass->course;
                    $perStudentCents = $perStudentByItem->get((int) $pivot['charge_item_id'])
                        ?? BillingCalculator::amountPerStudent(Money::toCents($course->total_value), $course->certification_percentage);
                    $paidFractions = $paid[$enrollment->id] ?? 0;

                    return [
                        ...$base,
                        'course' => $course->name,
                        'school_class' => $enrollment->schoolClass->name,
                        'student' => $enrollment->student->full_name,
                        'per_student_cents' => $perStudentCents,
                        'amount_cents' => $this->fractionsToCents(Money::decimalToFractions($pivot['amount'])),
                        'settlement_cents' => $this->fractionsToCents(Money::decimalToFractions($pivot['settlement_amount'])),
                        'paid_cents' => $this->fractionsToCents($paidFractions),
                        'balance_cents' => $this->fractionsToCents(BillingCalculator::openBalance($perStudentCents, $paidFractions)),
                    ];
                })
                ->sortBy('student')
                ->values()
                ->all();
        })->values();
    }

    /**
     * Totais do filtro: valor das cobranças, quanto já foi pago, quanto está
     * em aberto e quantos boletos estão retidos.
     *
     * @param  Collection<int, non-empty-array<string, mixed>>  $classRows
     * @return array{charges: int, amount_cents: int, paid_cents: int, open_cents: int, held_count: int, active_count: int}
     */
    public function totals(Collection $classRows): array
    {
        $byStatus = fn (string $status): int => (int) $classRows->where('status', $status)->sum('amount_cents');

        return [
            'charges' => $classRows->pluck('charge_id')->unique()->count(),
            'amount_cents' => (int) $classRows->sum('amount_cents'),
            'paid_cents' => $byStatus('paid'),
            'open_cents' => $byStatus('open'),
            'held_count' => $classRows->where('status', 'held')->pluck('charge_id')->unique()->count(),
            'active_count' => (int) $classRows->sum('active_count'),
        ];
    }

    /**
     * @param  Filters  $filters
     * @return Builder<Charge>
     */
    private function baseQuery(array $filters): Builder
    {
        $competence = 'COALESCE(charges.reference_month, CAST(charges.created_at AS DATE))';

        return Charge::query()
            ->where('charges.asaas_status', '!=', ChargeAsaasStatus::Cancelled)
            ->when($filters['partner_id'], fn (Builder $query, int $partnerId) => $query->where('charges.partner_id', $partnerId))
            ->when($filters['course_id'], fn (Builder $query, int $courseId) => $query->where(fn (Builder $query) => $query
                ->where('charges.course_id', $courseId)
                ->orWhereHas('items', fn (Builder $query) => $query->where('course_id', $courseId))))
            ->when($filters['from'], fn (Builder $query, string $from) => $query->whereRaw("{$competence} >= ?", [Carbon::createFromFormat('Y-m', $from)->startOfMonth()->toDateString()]))
            ->when($filters['to'], fn (Builder $query, string $to) => $query->whereRaw("{$competence} <= ?", [Carbon::createFromFormat('Y-m', $to)->endOfMonth()->toDateString()]))
            ->when($filters['status'] === 'held', fn (Builder $query) => $query->awaitingRelease())
            ->when($filters['status'] === 'paid', fn (Builder $query) => $query->where('charges.asaas_status', ChargeAsaasStatus::Paid))
            ->when($filters['status'] === 'open', fn (Builder $query) => $query
                ->whereIn('charges.asaas_status', [ChargeAsaasStatus::Pending, ChargeAsaasStatus::Overdue])
                ->where(fn (Builder $query) => $query->whereNull('charges.held_at')->orWhereNotNull('charges.released_at')));
    }

    /**
     * @return array<string, mixed>
     */
    private function chargeColumns(Charge $charge): array
    {
        $competence = $charge->reference_month ?? $charge->created_at;

        return [
            'charge_id' => $charge->id,
            'competence' => $competence?->format('m/Y'),
            'competence_sort' => $competence?->format('Y-m'),
            'partner' => $charge->partner->name,
            'type' => $charge->type === ChargeType::Monthly ? 'Mensal' : 'Única',
            'status' => $this->statusKey($charge),
            'status_label' => match ($this->statusKey($charge)) {
                'held' => 'Retido',
                'paid' => 'Paga',
                default => $charge->asaas_status->label(),
            },
            'due_date' => $charge->due_date?->format('d/m/Y'),
        ];
    }

    private function statusKey(Charge $charge): string
    {
        if ($charge->isAwaitingRelease()) {
            return 'held';
        }

        return $charge->asaas_status === ChargeAsaasStatus::Paid ? 'paid' : 'open';
    }

    /**
     * Parte de cada aluno em cada cobrança (charge_enrollment).
     *
     * @param  array<int, int>  $chargeIds
     * @return array<int, array<int, array{charge_item_id: int|null, amount: string, settlement_amount: string}>> [cobrança][matrícula]
     */
    private function pivotRows(array $chargeIds): array
    {
        $rows = [];

        foreach (array_chunk($chargeIds, 1000) as $chunk) {
            foreach (DB::table('charge_enrollment')->whereIn('charge_id', $chunk)->get(['charge_id', 'enrollment_id', 'charge_item_id', 'amount', 'settlement_amount']) as $row) {
                $rows[(int) $row->charge_id][(int) $row->enrollment_id] = [
                    'charge_item_id' => $row->charge_item_id !== null ? (int) $row->charge_item_id : null,
                    'amount' => (string) ($row->amount ?? '0'),
                    'settlement_amount' => (string) ($row->settlement_amount ?? '0'),
                ];
            }
        }

        return $rows;
    }

    /**
     * @param  array<int, int>  $enrollmentIds
     * @return array<int, int>
     */
    private function paidFractions(array $enrollmentIds): array
    {
        $sums = [];

        foreach (array_chunk($enrollmentIds, 1000) as $chunk) {
            DB::table('charge_enrollment')
                ->join('charges', 'charges.id', '=', 'charge_enrollment.charge_id')
                ->whereIn('charge_enrollment.enrollment_id', $chunk)
                ->where('charges.asaas_status', ChargeAsaasStatus::Paid->value)
                ->whereNotNull('charge_enrollment.amount')
                ->get(['charge_enrollment.enrollment_id', 'charge_enrollment.amount'])
                ->each(function ($row) use (&$sums): void {
                    $sums[(int) $row->enrollment_id] = ($sums[(int) $row->enrollment_id] ?? 0) + Money::decimalToFractions((string) $row->amount);
                });
        }

        return $sums;
    }

    private function fractionsToCents(int $fractions): int
    {
        return Money::divRound($fractions, Money::FRACTIONS_PER_CENT);
    }
}
