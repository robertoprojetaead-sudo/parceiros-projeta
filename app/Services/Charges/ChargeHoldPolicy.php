<?php

namespace App\Services\Charges;

use App\Services\Billing\Money;

/**
 * Decide se o boleto mensal consolidado fica retido (não vai ao Asaas até
 * alguém confirmar). Retém quando sai zerado, ou quando a quantidade de
 * alunos ativos varia pelo menos X% em relação ao mês anterior E a diferença
 * é de pelo menos N alunos — os dois juntos, para não reter uma entrada
 * isolada numa turma pequena. A variação é medida em alunos (decisão do
 * Beto, Fase 2), não em valor: o valor sobe naturalmente no mês do acerto
 * final sem que nada de estranho tenha acontecido.
 *
 * Aluno trancado conta como saída (e o destrancado, como entrada), como
 * qualquer aluno que deixa de estar ativo; o motivo mostra os trancamentos
 * separados para o Financeiro decidir rápido. Limites em
 * config('services.billing'). Sem mês anterior para comparar, só o boleto
 * zerado é retido.
 */
class ChargeHoldPolicy
{
    /**
     * @param  array{entries?: int, exits?: int, on_hold_exits?: int}  $movements  entradas e saídas do mês, para o motivo
     * @return list<string> motivos da retenção; vazio = pode enviar
     */
    public function reasons(int $totalCents, int $activeCount, ?int $previousCents, ?int $previousActiveCount, array $movements = []): array
    {
        if ($totalCents <= 0) {
            return ['Boleto zerado: nenhum valor a cobrar nesta competência.'];
        }

        if ($previousActiveCount === null || $previousActiveCount <= 0) {
            return [];
        }

        $studentDifference = abs($activeCount - $previousActiveCount);
        $variationPercent = $studentDifference * 100 / $previousActiveCount;

        $minVariation = (float) config('services.billing.hold_variation_percent', 30);
        $minStudents = (int) config('services.billing.hold_min_student_difference', 3);

        if ($variationPercent < $minVariation || $studentDifference < $minStudents) {
            return [];
        }

        $reason = sprintf(
            'Variação de %s%% nos alunos ativos em relação ao mês anterior (%d → %d, diferença de %d).',
            number_format($variationPercent, 1, ',', '.'),
            $previousActiveCount,
            $activeCount,
            $studentDifference,
        );

        if ($movements !== []) {
            $onHoldExits = $movements['on_hold_exits'] ?? 0;

            $reason .= sprintf(
                ' Entradas: %d. Saídas: %d (evadidos: %d, trancados: %d).',
                $movements['entries'] ?? 0,
                $movements['exits'] ?? 0,
                ($movements['exits'] ?? 0) - $onHoldExits,
                $onHoldExits,
            );
        }

        if ($previousCents !== null) {
            $reason .= sprintf(' Valor: %s → %s.', Money::format($previousCents), Money::format($totalCents));
        }

        return [$reason];
    }
}
