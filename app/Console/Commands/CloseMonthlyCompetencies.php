<?php

namespace App\Console\Commands;

use App\Enums\ChargeType;
use App\Enums\SchoolClassStatus;
use App\Exceptions\AsaasApiException;
use App\Exceptions\MissingSchoolClassDurationException;
use App\Exceptions\MonthlyChargeAlreadyClosedException;
use App\Exceptions\NoBillableEnrollmentsException;
use App\Mail\MonthlyCompetenciesReportMail;
use App\Models\SchoolClass;
use App\Models\User;
use App\Services\Charges\MonthlyChargeGenerator;
use Carbon\CarbonInterface;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

/**
 * Fecha automaticamente a competência do mês anterior para toda turma em
 * andamento com modalidade de cobrança Mensal — substitui o clique manual em
 * "Fechar competência" (ver ChargeController::generateFromSchoolClass), que
 * não escala para centenas de parceiros/milhares de turmas. Agendado
 * diariamente (ver routes/console.php), não só uma vez por mês: o comando é
 * idempotente por turma (MonthlyChargeAlreadyClosedException evita gerar
 * cobrança duplicada), então uma turma sem matrícula elegível ainda ou uma
 * falha pontual do Asaas não fica travada — a execução do dia seguinte tenta
 * de novo sozinha, dentro do mesmo mês de referência. Cada turma é tratada
 * de forma independente: uma falha isolada não impede as demais, e tudo o
 * que não foi um fechamento silencioso e bem-sucedido vira linha no
 * relatório por e-mail enviado ao final daquela execução — é a checagem
 * humana que substitui o clique.
 */
class CloseMonthlyCompetencies extends Command
{
    protected $signature = 'charges:close-monthly-competencies';

    protected $description = 'Fecha a competência mensal do mês anterior para as turmas com cobrança mensal e envia o relatório ao Financeiro';

    public function handle(MonthlyChargeGenerator $generator): int
    {
        $referenceMonth = now()->subMonthNoOverflow()->startOfMonth();

        $schoolClasses = SchoolClass::query()
            ->with('course.partner', 'course.billingModality')
            ->where('status', SchoolClassStatus::InProgress)
            ->whereHas('course.billingModality', fn ($query) => $query->where('charge_type', ChargeType::Monthly))
            ->get();

        $closed = [];
        $skipped = [];
        $failed = [];
        $alreadyClosedCount = 0;

        foreach ($schoolClasses as $schoolClass) {
            try {
                $charge = $generator->generate($schoolClass, $referenceMonth);

                $closed[] = [
                    'partner' => $schoolClass->course->partner->name,
                    'schoolClass' => $schoolClass->name,
                    'value' => $charge->charged_value,
                ];
            } catch (MonthlyChargeAlreadyClosedException) {
                // Já fechada antes do cron rodar (ex.: manualmente) — nada a fazer nem reportar.
                $alreadyClosedCount++;
            } catch (NoBillableEnrollmentsException) {
                $skipped[] = [
                    'partner' => $schoolClass->course->partner->name,
                    'schoolClass' => $schoolClass->name,
                ];
            } catch (MissingSchoolClassDurationException) {
                $failed[] = [
                    'partner' => $schoolClass->course->partner->name,
                    'schoolClass' => $schoolClass->name,
                    'reason' => 'Turma sem duração (em meses) configurada.',
                ];
            } catch (AsaasApiException $exception) {
                $failed[] = [
                    'partner' => $schoolClass->course->partner->name,
                    'schoolClass' => $schoolClass->name,
                    'reason' => $exception->getMessage(),
                ];
            }
        }

        if (count($closed) > 0 || count($skipped) > 0 || count($failed) > 0) {
            $this->sendReport($referenceMonth, $closed, $skipped, $failed);
        }

        $this->info(sprintf(
            'Competência %s: %d fechada(s), %d pulada(s), %d falha(s), %d já fechada(s) antes.',
            $referenceMonth->format('m/Y'),
            count($closed),
            count($skipped),
            count($failed),
            $alreadyClosedCount,
        ));

        return self::SUCCESS;
    }

    /**
     * @param  array<int, array{partner: string, schoolClass: string, value: string}>  $closed
     * @param  array<int, array{partner: string, schoolClass: string}>  $skipped
     * @param  array<int, array{partner: string, schoolClass: string, reason: string}>  $failed
     */
    private function sendReport(CarbonInterface $referenceMonth, array $closed, array $skipped, array $failed): void
    {
        $recipients = User::role('Financeiro')->where('is_active', true)->pluck('email');

        if ($recipients->isEmpty()) {
            return;
        }

        Mail::to($recipients)->send(new MonthlyCompetenciesReportMail($referenceMonth, $closed, $skipped, $failed));
    }
}
