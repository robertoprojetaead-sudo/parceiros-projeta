<?php

namespace App\Services\Charges;

use App\Enums\ChargeAsaasStatus;
use App\Enums\ChargeHistoryAction;
use App\Enums\ChargeItemMovementType;
use App\Enums\ChargeType;
use App\Enums\EnrollmentStatus;
use App\Enums\SchoolClassStatus;
use App\Exceptions\AsaasApiException;
use App\Exceptions\InvalidBillingModalityException;
use App\Exceptions\MissingSchoolClassDurationException;
use App\Exceptions\MonthlyChargeAlreadyClosedException;
use App\Exceptions\NoBillableEnrollmentsException;
use App\Models\Charge;
use App\Models\ChargeHistory;
use App\Models\ChargeItem;
use App\Models\Enrollment;
use App\Models\Partner;
use App\Models\SchoolClass;
use App\Services\Asaas\AsaasClient;
use App\Services\Billing\BillingCalculator;
use App\Services\Billing\EnrollmentStatusTimeline;
use App\Services\Billing\Money;
use Carbon\CarbonInterface;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Fecha a competência mensal de uma INSTITUIÇÃO: um boleto único somando
 * todas as turmas mensais em andamento, com uma linha por turma
 * (App\Models\ChargeItem) e a parte de cada aluno gravada em
 * charge_enrollment. Fórmulas em App\Services\Billing\BillingCalculator:
 *
 *   valor por aluno = valor do curso × percentual
 *   parcela         = valor por aluno ÷ duração × ativos no fechamento
 *   acerto (último mês da turma) = Σ (valor por aluno − já cobrado do aluno)
 *
 * "Ativos no fechamento" = status Ativa ou Concluinte no último dia da
 * competência, pelo histórico de status (EnrollmentStatusTimeline).
 *
 * O boleto pode ficar RETIDO (ChargeHoldPolicy): é gravado, mas só vai ao
 * Asaas quando alguém confirma (release()).
 *
 * Usado pelo fechamento automático diário (CloseMonthlyCompetencies) e pelo
 * botão "Fechar competência" da turma (ChargeController), que fecha a
 * competência da instituição daquela turma.
 */
class MonthlyChargeGenerator
{
    public function __construct(
        private readonly AsaasClient $asaas,
        private readonly AsaasCustomerResolver $customerResolver,
        private readonly ChargeNotifier $chargeNotifier,
        private readonly ChargeHoldPolicy $holdPolicy,
    ) {}

    /**
     * Fechamento a partir de uma turma (botão manual): valida a turma e
     * fecha a competência da instituição inteira.
     *
     * @throws InvalidBillingModalityException
     * @throws MonthlyChargeAlreadyClosedException
     * @throws MissingSchoolClassDurationException
     * @throws NoBillableEnrollmentsException
     * @throws AsaasApiException
     */
    public function generate(SchoolClass $schoolClass, CarbonInterface $referenceMonth, ?int $createdBy = null): Charge
    {
        $schoolClass->loadMissing('course.partner', 'course.billingModality');

        if ($schoolClass->course->billingModality->charge_type !== ChargeType::Monthly) {
            throw new InvalidBillingModalityException;
        }

        if ($schoolClass->duration_months === null) {
            throw new MissingSchoolClassDurationException;
        }

        $result = $this->generateForPartner($schoolClass->course->partner, $referenceMonth, $createdBy, $schoolClass);

        if (! $result->charge) {
            throw new NoBillableEnrollmentsException;
        }

        return $result->charge;
    }

    /**
     * @param  SchoolClass|null  $includeClass  turma do fechamento manual: entra mesmo que ainda não esteja "em andamento"
     *
     * @throws MonthlyChargeAlreadyClosedException
     * @throws AsaasApiException
     */
    public function generateForPartner(Partner $partner, CarbonInterface $referenceMonth, ?int $createdBy = null, ?SchoolClass $includeClass = null): MonthlyClosingResult
    {
        $referenceMonth = Carbon::parse($referenceMonth)->startOfMonth();

        if ($existingCharge = $this->consolidatedChargeFor($partner, $referenceMonth)) {
            throw new MonthlyChargeAlreadyClosedException($existingCharge);
        }

        $schoolClasses = $this->billableSchoolClasses($partner, $includeClass);

        $lines = [];
        $skipped = [];
        $warned = [];

        foreach ($schoolClasses as $schoolClass) {
            $warnings = [];
            $line = $this->buildLine($schoolClass, $referenceMonth, $warnings);

            foreach ($warnings as $warning) {
                $warned[] = ['schoolClass' => $schoolClass, 'reason' => $warning];
            }

            if (is_string($line)) {
                $skipped[] = ['schoolClass' => $schoolClass, 'reason' => $line];
            } elseif ($line !== null) {
                $lines[] = $line;
            }
        }

        if ($lines === []) {
            return new MonthlyClosingResult(null, $skipped, $warned);
        }

        $charge = $this->persist($partner, $referenceMonth, $lines, $createdBy);

        if (! $charge->isAwaitingRelease()) {
            try {
                $this->sendToAsaas($charge);
            } catch (Throwable $exception) {
                // Sem boleto no Asaas, não fica cobrança órfã no banco: a
                // próxima execução do fechamento tenta de novo.
                $charge->delete();

                throw $exception;
            }
        }

        return new MonthlyClosingResult($charge->fresh(['items', 'partner']), $skipped, $warned);
    }

    /**
     * Confirma um boleto retido: envia ao Asaas e notifica a instituição.
     *
     * @throws AsaasApiException
     */
    public function release(Charge $charge, int $releasedBy): Charge
    {
        $this->sendToAsaas($charge);

        $charge->update([
            'released_at' => now(),
            'released_by' => $releasedBy,
        ]);

        return $charge;
    }

    /**
     * "Recalcular" um boleto retido depois de corrigir as matrículas: cancela
     * o retido (nunca foi ao Asaas, então não há estorno) e fecha a
     * competência da instituição de novo com os dados atuais. O novo boleto
     * passa pela regra de retenção outra vez. Se o novo fechamento falhar
     * (ex.: Asaas fora do ar), tudo volta atrás e o retido continua valendo.
     *
     * @throws AsaasApiException
     * @throws MonthlyChargeAlreadyClosedException
     */
    public function recalculate(Charge $charge, int $recalculatedBy): MonthlyClosingResult
    {
        return DB::transaction(function () use ($charge, $recalculatedBy): MonthlyClosingResult {
            $charge->update(['asaas_status' => ChargeAsaasStatus::Cancelled]);

            ChargeHistory::create([
                'charge_id' => $charge->id,
                'user_id' => $recalculatedBy,
                'action' => ChargeHistoryAction::Recalculated,
                'previous_charged_value' => $charge->charged_value,
                'previous_due_date' => $charge->due_date,
            ]);

            return $this->generateForPartner($charge->partner, $charge->reference_month, $recalculatedBy);
        });
    }

    public function consolidatedChargeFor(Partner $partner, CarbonInterface $referenceMonth): ?Charge
    {
        return Charge::query()
            ->where('partner_id', $partner->id)
            ->where('type', ChargeType::Monthly)
            ->whereNull('school_class_id')
            ->whereDate('reference_month', $referenceMonth->copy()->startOfMonth())
            ->where('asaas_status', '!=', ChargeAsaasStatus::Cancelled)
            ->first();
    }

    /**
     * Mês da turma em que cai a competência: 1 = mês de início.
     */
    public static function monthIndex(SchoolClass $schoolClass, CarbonInterface $referenceMonth): int
    {
        $start = $schoolClass->start_date;

        return ($referenceMonth->year - $start->year) * 12 + ($referenceMonth->month - $start->month) + 1;
    }

    /**
     * @return Collection<int, SchoolClass>
     */
    private function billableSchoolClasses(Partner $partner, ?SchoolClass $includeClass): Collection
    {
        return SchoolClass::query()
            ->with('course.billingModality', 'enrollments.statusHistories')
            ->whereHas('course', fn ($query) => $query->where('partner_id', $partner->id))
            ->whereHas('course.billingModality', fn ($query) => $query->where('charge_type', ChargeType::Monthly))
            ->where(function ($query) use ($includeClass): void {
                $query->where('status', SchoolClassStatus::InProgress);

                if ($includeClass) {
                    $query->orWhere('id', $includeClass->id);
                }
            })
            ->orderBy('id')
            ->get();
    }

    /**
     * Linha da turma na competência, um motivo (string) se a turma ficou de
     * fora com algo a corrigir, ou null se simplesmente não há o que cobrar
     * (turma ainda não começou, ou acerto já cobrado e ninguém com saldo).
     *
     * @param  list<string>  $warnings  avisos da turma (ela entra no boleto mesmo assim)
     * @return array<string, mixed>|string|null
     */
    private function buildLine(SchoolClass $schoolClass, CarbonInterface $referenceMonth, array &$warnings): array|string|null
    {
        $closedPerClass = Charge::query()
            ->where('school_class_id', $schoolClass->id)
            ->where('type', ChargeType::Monthly)
            ->whereDate('reference_month', $referenceMonth)
            ->where('asaas_status', '!=', ChargeAsaasStatus::Cancelled)
            ->exists();

        if ($closedPerClass) {
            return MonthlyClosingResult::ALREADY_CLOSED_PER_CLASS;
        }

        if ($schoolClass->duration_months === null) {
            return MonthlyClosingResult::MISSING_DURATION;
        }

        $duration = $schoolClass->duration_months;

        // Sem data de início não dá para saber qual é o último mês: a turma
        // continua pagando a parcela (como antes da Fase 1), mas o acerto
        // final não é calculado — o relatório avisa para corrigir a turma.
        if ($schoolClass->start_date === null) {
            $warnings[] = MonthlyClosingResult::MISSING_START_DATE;
            $monthIndex = 0;
            $isFinal = false;
        } else {
            $monthIndex = self::monthIndex($schoolClass, $referenceMonth);

            if ($monthIndex < 1) {
                return null;
            }

            $isFinal = $monthIndex >= $duration;
        }

        // Acerto final já cobrado: a turma só volta ao boleto se algum aluno
        // ativo ainda deve parte do valor por aluno (ex.: incluído depois do
        // acerto, com data num mês já fechado) — acerto complementar.
        $isComplement = $monthIndex > $duration && $this->hasSettlement($schoolClass);

        $monthEnd = $referenceMonth->copy()->endOfMonth();
        $previousMonthEnd = $referenceMonth->copy()->subMonthNoOverflow()->endOfMonth();

        $activeIds = array_values($schoolClass->enrollments
            ->filter(fn (Enrollment $enrollment) => EnrollmentStatusTimeline::isBillableOn($enrollment, $monthEnd))
            ->map(fn (Enrollment $enrollment): int => $enrollment->id)
            ->sort()->all());

        $previousActiveIds = $monthIndex !== 1
            ? $schoolClass->enrollments
                ->filter(fn (Enrollment $enrollment) => EnrollmentStatusTimeline::isBillableOn($enrollment, $previousMonthEnd))
                ->pluck('id')->all()
            : [];

        $course = $schoolClass->course;
        $courseValueCents = Money::toCents($course->total_value);
        $perStudentCents = BillingCalculator::amountPerStudent($courseValueCents, $course->certification_percentage);

        if ($isComplement) {
            $activeIds = $this->stillOwing($activeIds, $perStudentCents);

            if ($activeIds === []) {
                return null;
            }

            // Só os alunos com saldo entram, todos como entrada nesta linha.
            $previousActiveIds = [];
        }

        if ($activeIds === []) {
            return MonthlyClosingResult::NO_BILLABLE_ENROLLMENTS;
        }

        $enrollmentsById = $schoolClass->enrollments->keyBy('id');
        $movements = [];

        foreach (array_diff($activeIds, $previousActiveIds) as $enrollmentId) {
            $movements[] = ['enrollment_id' => $enrollmentId, 'movement' => ChargeItemMovementType::Entry, 'status_at_close' => EnrollmentStatusTimeline::statusOn($enrollmentsById[$enrollmentId], $monthEnd)];
        }

        foreach (array_diff($previousActiveIds, $activeIds) as $enrollmentId) {
            $movements[] = ['enrollment_id' => $enrollmentId, 'movement' => ChargeItemMovementType::Exit, 'status_at_close' => EnrollmentStatusTimeline::statusOn($enrollmentsById[$enrollmentId], $monthEnd)];
        }

        $installmentCents = $monthIndex <= $duration
            ? BillingCalculator::monthlyInstallment($perStudentCents, $duration, count($activeIds))
            : 0;
        $installmentShares = BillingCalculator::splitInstallment($installmentCents, $activeIds);

        $settlementCents = 0;
        $settlementShares = array_fill_keys($activeIds, 0);

        if ($isFinal) {
            $billed = $this->billedFractions($activeIds);

            foreach ($installmentShares as $enrollmentId => $share) {
                $billed[$enrollmentId] += $share;
            }

            $settlement = BillingCalculator::finalSettlement($perStudentCents, $billed);
            $settlementCents = $settlement['total_cents'];
            $settlementShares = $settlement['shares'];
        }

        return [
            'schoolClass' => $schoolClass,
            'course' => $course,
            'monthIndex' => $monthIndex,
            'isFinal' => $isFinal,
            'courseValueCents' => $courseValueCents,
            'perStudentCents' => $perStudentCents,
            'activeIds' => $activeIds,
            'entries' => count(array_diff($activeIds, $previousActiveIds)),
            'exits' => count(array_diff($previousActiveIds, $activeIds)),
            'onHoldExits' => count(array_filter($movements, fn (array $movement): bool => $movement['movement'] === ChargeItemMovementType::Exit && $movement['status_at_close'] === EnrollmentStatus::OnHold)),
            'movements' => $movements,
            'installmentCents' => $installmentCents,
            'settlementCents' => $settlementCents,
            'installmentShares' => $installmentShares,
            'settlementShares' => $settlementShares,
            // Valor base antes do percentual, como era gravado na cobrança por turma.
            'baseCents' => $monthIndex <= $duration ? Money::divRound($courseValueCents * count($activeIds), $duration) : 0,
        ];
    }

    private function hasSettlement(SchoolClass $schoolClass): bool
    {
        return ChargeItem::query()
            ->where('school_class_id', $schoolClass->id)
            ->where('is_final', true)
            ->whereHas('charge', fn ($query) => $query->where('asaas_status', '!=', ChargeAsaasStatus::Cancelled))
            ->exists();
    }

    /**
     * Alunos que ainda devem ao menos 1 centavo do valor por aluno, contando
     * tudo o que já foi cobrado deles. Resíduos de arredondamento (menos de
     * 1 centavo) não geram acerto complementar.
     *
     * @param  list<int>  $enrollmentIds
     * @return list<int>
     */
    private function stillOwing(array $enrollmentIds, int $perStudentCents): array
    {
        $full = $perStudentCents * Money::FRACTIONS_PER_CENT;

        return array_values(array_keys(array_filter(
            $this->billedFractions($enrollmentIds),
            fn (int $billed): bool => $full - $billed >= Money::FRACTIONS_PER_CENT,
        )));
    }

    /**
     * Quanto já foi cobrado de cada aluno (frações), em cobranças não canceladas.
     *
     * @param  list<int>  $enrollmentIds
     * @return array<int, int>
     */
    private function billedFractions(array $enrollmentIds): array
    {
        $billed = array_fill_keys($enrollmentIds, 0);

        DB::table('charge_enrollment')
            ->join('charges', 'charges.id', '=', 'charge_enrollment.charge_id')
            ->whereIn('charge_enrollment.enrollment_id', $enrollmentIds)
            ->whereNotNull('charge_enrollment.amount')
            ->where('charges.asaas_status', '!=', ChargeAsaasStatus::Cancelled->value)
            ->get(['charge_enrollment.enrollment_id', 'charge_enrollment.amount'])
            ->each(function ($row) use (&$billed): void {
                $billed[(int) $row->enrollment_id] += Money::decimalToFractions((string) $row->amount);
            });

        return $billed;
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     */
    private function persist(Partner $partner, CarbonInterface $referenceMonth, array $lines, ?int $createdBy): Charge
    {
        $totalCents = array_sum(array_map(fn ($line) => $line['installmentCents'] + $line['settlementCents'], $lines));
        $settlementCents = array_sum(array_column($lines, 'settlementCents'));
        $installmentCents = array_sum(array_column($lines, 'installmentCents'));
        $baseCents = array_sum(array_column($lines, 'baseCents'));
        $activeCount = array_sum(array_map(fn ($line) => count($line['activeIds']), $lines));

        $courseIds = array_unique(array_map(fn ($line) => $line['course']->id, $lines));
        $percentages = array_unique(array_map(fn ($line) => (string) $line['course']->certification_percentage, $lines));
        $appliedPercentage = count($percentages) === 1
            ? (float) reset($percentages)
            : ($baseCents > 0 ? round($installmentCents * 100 / $baseCents, 2) : 0.0);

        [$previousCents, $previousActiveCount] = $this->previousMonth($partner, $referenceMonth);
        $holdReasons = $this->holdPolicy->reasons($totalCents, $activeCount, $previousCents, $previousActiveCount, [
            'entries' => array_sum(array_column($lines, 'entries')),
            'exits' => array_sum(array_column($lines, 'exits')),
            'on_hold_exits' => array_sum(array_column($lines, 'onHoldExits')),
        ]);

        try {
            return DB::transaction(function () use ($partner, $referenceMonth, $lines, $createdBy, $totalCents, $settlementCents, $baseCents, $activeCount, $courseIds, $appliedPercentage, $previousCents, $previousActiveCount, $holdReasons): Charge {
                $charge = Charge::create([
                    'partner_id' => $partner->id,
                    'course_id' => count($courseIds) === 1 ? reset($courseIds) : null,
                    'school_class_id' => null,
                    'type' => ChargeType::Monthly,
                    'reference_month' => $referenceMonth,
                    'base_value' => $baseCents / 100,
                    'applied_percentage' => $appliedPercentage,
                    'charged_value' => $totalCents / 100,
                    'active_count' => $activeCount,
                    'settlement_amount' => $settlementCents / 100,
                    'previous_charged_value' => $previousCents !== null ? $previousCents / 100 : null,
                    'previous_active_count' => $previousActiveCount,
                    'due_date' => null,
                    'asaas_status' => ChargeAsaasStatus::Pending,
                    'held_at' => $holdReasons !== [] ? now() : null,
                    'hold_reasons' => $holdReasons !== [] ? $holdReasons : null,
                    'created_by' => $createdBy,
                ]);

                foreach ($lines as $line) {
                    $item = $charge->items()->create([
                        'course_id' => $line['course']->id,
                        'school_class_id' => $line['schoolClass']->id,
                        'month_index' => $line['monthIndex'],
                        'is_final' => $line['isFinal'],
                        'course_total_value' => $line['courseValueCents'] / 100,
                        'applied_percentage' => $line['course']->certification_percentage,
                        'duration_months' => $line['schoolClass']->duration_months,
                        'per_student_value' => $line['perStudentCents'] / 100,
                        'active_count' => count($line['activeIds']),
                        'entries_count' => $line['entries'],
                        'exits_count' => $line['exits'],
                        'on_hold_exits_count' => $line['onHoldExits'],
                        'installment_amount' => $line['installmentCents'] / 100,
                        'settlement_amount' => $line['settlementCents'] / 100,
                        'amount' => ($line['installmentCents'] + $line['settlementCents']) / 100,
                    ]);

                    $pivot = [];

                    foreach ($line['activeIds'] as $enrollmentId) {
                        $installment = $line['installmentShares'][$enrollmentId] ?? 0;
                        $settlement = $line['settlementShares'][$enrollmentId] ?? 0;

                        $pivot[$enrollmentId] = [
                            'charge_item_id' => $item->id,
                            'amount' => Money::fractionsToDecimal($installment + $settlement),
                            'settlement_amount' => Money::fractionsToDecimal($settlement),
                        ];
                    }

                    $charge->enrollments()->attach($pivot);

                    foreach ($line['movements'] as $movement) {
                        $item->movements()->create($movement);
                    }
                }

                return $charge;
            });
        } catch (QueryException $exception) {
            // Índice único charges_partner_monthly_unique: outra execução
            // fechou a mesma competência ao mesmo tempo.
            if (str_contains($exception->getMessage(), 'charges_partner_monthly_unique')) {
                throw new MonthlyChargeAlreadyClosedException($this->consolidatedChargeFor($partner, $referenceMonth));
            }

            throw $exception;
        }
    }

    /**
     * Valor e alunos ativos do mês anterior da instituição, para a retenção:
     * o boleto consolidado, ou a soma das cobranças antigas por turma.
     *
     * @return array{0: int|null, 1: int|null}
     */
    private function previousMonth(Partner $partner, CarbonInterface $referenceMonth): array
    {
        $previousMonth = $referenceMonth->copy()->subMonthNoOverflow()->startOfMonth();
        $consolidated = $this->consolidatedChargeFor($partner, $previousMonth);

        if ($consolidated) {
            return [Money::toCents($consolidated->charged_value), $consolidated->active_count];
        }

        $legacy = Charge::query()
            ->with('schoolClass', 'course')
            ->where('partner_id', $partner->id)
            ->where('type', ChargeType::Monthly)
            ->whereNotNull('school_class_id')
            ->whereDate('reference_month', $previousMonth)
            ->where('asaas_status', '!=', ChargeAsaasStatus::Cancelled)
            ->get();

        if ($legacy->isEmpty()) {
            return [null, null];
        }

        $activeCount = 0;

        foreach ($legacy as $charge) {
            $duration = $charge->schoolClass?->duration_months;
            $courseValue = (float) $charge->course?->total_value;

            if (! $duration || $courseValue <= 0) {
                return [$legacy->sum(fn (Charge $charge) => Money::toCents($charge->charged_value)), null];
            }

            // A cobrança antiga não guardava a quantidade de alunos, mas o
            // valor base é valor do curso × alunos ÷ duração.
            $activeCount += (int) round((float) $charge->base_value * $duration / $courseValue);
        }

        return [$legacy->sum(fn (Charge $charge) => Money::toCents($charge->charged_value)), $activeCount];
    }

    /**
     * @throws AsaasApiException
     */
    private function sendToAsaas(Charge $charge): void
    {
        $charge->loadMissing('partner', 'items');
        $dueDate = now()->addDays((int) config('services.asaas.default_due_days'));

        $customerId = $this->customerResolver->resolve($charge->partner);

        $payment = $this->asaas->createBoletoCharge(
            $customerId,
            (float) $charge->charged_value,
            $dueDate,
            $description = AsaasDescription::monthly($charge),
            "partner:{$charge->partner_id}:{$charge->reference_month->format('Y-m')}",
        );

        $charge->update([
            'asaas_charge_id' => $payment['id'],
            'boleto_url' => $payment['invoiceUrl'] ?? $payment['bankSlipUrl'] ?? null,
            'asaas_description' => $description,
            'due_date' => $dueDate,
        ]);

        $this->chargeNotifier->notifyPartner($charge);
    }
}
