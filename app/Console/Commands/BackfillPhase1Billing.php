<?php

namespace App\Console\Commands;

use App\Enums\CertificateStatus;
use App\Enums\ChargeAsaasStatus;
use App\Enums\ChargeType;
use App\Enums\EnrollmentStatus;
use App\Enums\EnrollmentStatusChangeSource;
use App\Models\Charge;
use App\Models\ChargeItem;
use App\Models\Enrollment;
use App\Services\Billing\EnrollmentStatusChanger;
use App\Services\Billing\Money;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Carga inicial da Fase 1 sobre os dados que já existem. Por padrão só
 * mostra a prévia; grava apenas com --force. Rodar depois das migrations
 * (e do backup do banco).
 *
 * 1. Histórico: uma linha inicial por matrícula sem histórico (status atual,
 *    data = data da matrícula, origem = carga inicial).
 * 2. Valor por aluno nas cobranças avulsas antigas (dado exato: valor da
 *    cobrança, repartido entre as matrículas dela).
 * 3. Valor por aluno nas cobranças mensais antigas POR TURMA, que não
 *    guardavam quem foi cobrado: a quantidade de alunos sai do valor base
 *    (valor do curso × alunos ÷ duração). Só grava quando as matrículas
 *    candidatas daquele mês batem exatamente com essa quantidade; o resto
 *    vai para conferência manual. Sem isso, o acerto final dessas turmas
 *    cobraria de novo os meses antigos.
 * 4. Turmas mensais com certificado emitido sem acerto final: só relatório.
 */
class BackfillPhase1Billing extends Command
{
    protected $signature = 'billing:backfill-phase1 {--force : Grava as alterações (sem esta opção, só mostra a prévia)}';

    protected $description = 'Carga inicial da base financeira (histórico de matrículas e valor por aluno nas cobranças antigas)';

    public function handle(EnrollmentStatusChanger $statusChanger): int
    {
        $write = (bool) $this->option('force');

        $this->info($write ? 'Gravando a carga inicial.' : 'PRÉVIA — nada será gravado. Use --force para gravar.');

        DB::transaction(function () use ($write, $statusChanger): void {
            $this->backfillHistories($write, $statusChanger);
            $this->backfillSingleCharges($write);
            $this->backfillLegacyMonthlyCharges($write);
        });

        $this->reportCertificatesWithoutSettlement();

        return self::SUCCESS;
    }

    private function backfillHistories(bool $write, EnrollmentStatusChanger $statusChanger): void
    {
        $enrollments = Enrollment::query()->whereDoesntHave('statusHistories')->get();

        $this->line("1. Histórico: {$enrollments->count()} matrícula(s) sem histórico recebem a linha inicial.");

        if ($write) {
            $enrollments->each(fn (Enrollment $enrollment) => $statusChanger->recordInitial(
                $enrollment,
                null,
                EnrollmentStatusChangeSource::Backfill,
                'Carga inicial da Fase 1: status atual a partir da data da matrícula.',
            ));
        }
    }

    private function backfillSingleCharges(bool $write): void
    {
        $charges = Charge::query()
            ->where('type', ChargeType::Single)
            ->where(function ($query): void {
                $query->where(fn ($query) => $query->whereNotNull('enrollment_id')->whereDoesntHave('enrollments'))
                    ->orWhereHas('enrollments', fn ($query) => $query->whereNull('charge_enrollment.amount'));
            })
            ->with('enrollments')
            ->get();

        $this->line("2. Cobranças avulsas sem valor por aluno: {$charges->count()}.");

        if (! $write) {
            return;
        }

        foreach ($charges as $charge) {
            $ids = $charge->enrollments->pluck('id')->sort()->values()->all();

            if ($ids === [] && $charge->enrollment_id) {
                $charge->enrollments()->attach($charge->enrollment_id, [
                    'amount' => Money::fractionsToDecimal(Money::toCents($charge->charged_value) * Money::FRACTIONS_PER_CENT),
                ]);

                continue;
            }

            $shares = Money::allocate(Money::toCents($charge->charged_value) * Money::FRACTIONS_PER_CENT, array_fill_keys($ids, 1));

            foreach ($shares as $enrollmentId => $fractions) {
                $charge->enrollments()->updateExistingPivot($enrollmentId, ['amount' => Money::fractionsToDecimal($fractions)]);
            }
        }
    }

    private function backfillLegacyMonthlyCharges(bool $write): void
    {
        $charges = Charge::query()
            ->where('type', ChargeType::Monthly)
            ->whereNotNull('school_class_id')
            ->where('asaas_status', '!=', ChargeAsaasStatus::Cancelled)
            ->whereDoesntHave('enrollments')
            ->with('schoolClass.enrollments', 'course')
            ->orderBy('school_class_id')
            ->orderBy('reference_month')
            ->get();

        $this->line("3. Cobranças mensais antigas por turma sem valor por aluno: {$charges->count()}.");

        $rows = [];

        foreach ($charges as $charge) {
            $schoolClass = $charge->schoolClass;
            $duration = $schoolClass?->duration_months;
            $courseValue = (float) $charge->course?->total_value;
            $monthEnd = Carbon::parse($charge->reference_month)->endOfMonth();

            $expected = $duration && $courseValue > 0
                ? (int) round((float) $charge->base_value * $duration / $courseValue)
                : null;

            $candidates = $schoolClass?->enrollments
                ->filter(fn (Enrollment $enrollment) => $enrollment->enrollment_date->lte($monthEnd))
                ->filter(fn (Enrollment $enrollment) => in_array($enrollment->status, [EnrollmentStatus::Active, EnrollmentStatus::Graduating], true))
                ->pluck('id')->sort()->values()->all() ?? [];

            $matches = $expected !== null && $expected === count($candidates);

            $rows[] = [
                $schoolClass?->name ?? '—',
                $charge->reference_month->format('m/Y'),
                'R$ '.number_format((float) $charge->charged_value, 2, ',', '.'),
                $expected ?? '?',
                count($candidates),
                $matches ? 'ok' : 'CONFERIR',
            ];

            if ($write && $matches) {
                $shares = Money::allocate(Money::toCents($charge->charged_value) * Money::FRACTIONS_PER_CENT, array_fill_keys($candidates, 1));

                $charge->enrollments()->attach(array_map(
                    fn (int $fractions) => ['amount' => Money::fractionsToDecimal($fractions)],
                    $shares,
                ));
            }
        }

        if ($rows !== []) {
            $this->table(['Turma', 'Competência', 'Valor', 'Alunos cobrados', 'Candidatos hoje', 'Situação'], $rows);
            $this->warn('Linhas CONFERIR não foram gravadas: a quantidade de alunos daquele mês não bate com as matrículas ativas hoje. Ajuste manualmente antes do último mês da turma.');
        }
    }

    private function reportCertificatesWithoutSettlement(): void
    {
        $enrollments = Enrollment::query()
            ->whereHas('certificate', fn ($query) => $query->where('status', CertificateStatus::Issued))
            ->whereHas('schoolClass.course.billingModality', fn ($query) => $query->where('charge_type', ChargeType::Monthly))
            ->whereNotIn('school_class_id', ChargeItem::query()->where('is_final', true)->select('school_class_id'))
            ->with('student', 'schoolClass')
            ->get();

        $this->line("4. Certificados mensais emitidos sem acerto final: {$enrollments->count()} (só relatório, nada é cobrado).");

        if ($enrollments->isNotEmpty()) {
            $this->table(
                ['Turma', 'Aluno'],
                $enrollments->map(fn (Enrollment $enrollment) => [$enrollment->schoolClass->name, $enrollment->student->full_name])->all(),
            );
        }
    }
}
