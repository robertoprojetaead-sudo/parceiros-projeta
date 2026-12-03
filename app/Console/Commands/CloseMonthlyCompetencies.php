<?php

namespace App\Console\Commands;

use App\Enums\ChargeType;
use App\Enums\SchoolClassStatus;
use App\Exceptions\AsaasApiException;
use App\Exceptions\MonthlyChargeAlreadyClosedException;
use App\Mail\MonthlyCompetenciesReportMail;
use App\Models\Partner;
use App\Models\User;
use App\Services\Charges\MonthlyChargeGenerator;
use App\Services\Charges\MonthlyClosingResult;
use Carbon\CarbonInterface;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

/**
 * Fecha automaticamente a competência do mês anterior: um boleto único por
 * instituição, somando as turmas em andamento com modalidade Mensal (ver
 * MonthlyChargeGenerator::generateForPartner). Boletos retidos pela regra de
 * variação não vão ao Asaas e aparecem no relatório e no painel.
 *
 * Histórico: antes da Fase 1 era uma cobrança por turma — substitui o clique manual em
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

        $partners = Partner::query()
            ->whereHas('courses', fn ($query) => $query
                ->whereHas('billingModality', fn ($query) => $query->where('charge_type', ChargeType::Monthly))
                ->whereHas('schoolClasses', fn ($query) => $query->where('status', SchoolClassStatus::InProgress)))
            ->orderBy('id')
            ->get();

        $closed = [];
        $held = [];
        $skipped = [];
        $failed = [];
        $alreadyClosedCount = 0;

        foreach ($partners as $partner) {
            try {
                $result = $generator->generateForPartner($partner, $referenceMonth);
            } catch (MonthlyChargeAlreadyClosedException) {
                // Já fechada antes do cron rodar (ex.: manualmente) — nada a fazer nem reportar.
                $alreadyClosedCount++;

                continue;
            } catch (AsaasApiException $exception) {
                $failed[] = [
                    'partner' => $partner->name,
                    'schoolClass' => 'Boleto da instituição',
                    'reason' => $exception->getMessage(),
                ];

                continue;
            }

            foreach ($result->skipped as $item) {
                $row = ['partner' => $partner->name, 'schoolClass' => $item['schoolClass']->name];

                if ($item['reason'] === MonthlyClosingResult::NO_BILLABLE_ENROLLMENTS) {
                    $skipped[] = $row;
                } elseif ($item['reason'] !== MonthlyClosingResult::ALREADY_CLOSED_PER_CLASS) {
                    $failed[] = [...$row, 'reason' => MonthlyClosingResult::describe($item['reason'])];
                }
            }

            foreach ($result->warnings as $item) {
                $failed[] = [
                    'partner' => $partner->name,
                    'schoolClass' => $item['schoolClass']->name,
                    'reason' => MonthlyClosingResult::describe($item['reason']),
                ];
            }

            if (! $result->charge) {
                continue;
            }

            $row = [
                'partner' => $partner->name,
                'schoolClass' => $result->charge->items->count().' turma(s)',
                'value' => $result->charge->charged_value,
            ];

            if ($result->charge->isAwaitingRelease()) {
                $held[] = [...$row, 'reason' => implode(' ', $result->charge->hold_reasons ?? [])];
            } else {
                $closed[] = $row;

                if ($result->charge->report_sent_at === null) {
                    $failed[] = [
                        'partner' => $partner->name,
                        'schoolClass' => 'Boleto da instituição',
                        'reason' => 'Boleto enviado ao Asaas, mas o e-mail com o boleto e o relatório não chegou à instituição. Use "Reenviar" na cobrança.',
                    ];
                }
            }
        }

        if (count($closed) > 0 || count($held) > 0 || count($skipped) > 0 || count($failed) > 0) {
            $this->sendReport($referenceMonth, $closed, $skipped, $failed, $held);
        }

        $this->info(sprintf(
            'Competência %s: %d boleto(s) enviado(s), %d retido(s), %d turma(s) pulada(s), %d falha(s), %d já fechada(s) antes.',
            $referenceMonth->format('m/Y'),
            count($closed),
            count($held),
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
     * @param  array<int, array{partner: string, schoolClass: string, value: string, reason: string}>  $held
     */
    private function sendReport(CarbonInterface $referenceMonth, array $closed, array $skipped, array $failed, array $held): void
    {
        $recipients = User::role('Financeiro')->where('is_active', true)->pluck('email');

        if ($recipients->isEmpty()) {
            return;
        }

        Mail::to($recipients)->send(new MonthlyCompetenciesReportMail($referenceMonth, $closed, $skipped, $failed, $held));
    }
}
