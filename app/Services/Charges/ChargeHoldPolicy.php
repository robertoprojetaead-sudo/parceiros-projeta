<?php

namespace App\Services\Charges;

use App\Services\Billing\Money;

/**
 * Decide se o boleto mensal consolidado fica retido (não vai ao Asaas até
 * alguém confirmar). Retém quando sai zerado, ou quando o valor varia pelo
 * menos X% em relação ao mês anterior E a quantidade de alunos ativos muda
 * pelo menos N — os dois juntos, para não reter a variação normal do acerto
 * final nem uma entrada isolada. Limites em config('services.billing').
 * Sem mês anterior para comparar, só o boleto zerado é retido.
 */
class ChargeHoldPolicy
{
    /**
     * @return list<string> motivos da retenção; vazio = pode enviar
     */
    public function reasons(int $totalCents, int $activeCount, ?int $previousCents, ?int $previousActiveCount): array
    {
        if ($totalCents <= 0) {
            return ['Boleto zerado: nenhum valor a cobrar nesta competência.'];
        }

        if ($previousCents === null || $previousCents <= 0 || $previousActiveCount === null) {
            return [];
        }

        $variationPercent = abs($totalCents - $previousCents) * 100 / $previousCents;
        $studentDifference = abs($activeCount - $previousActiveCount);

        $minVariation = (float) config('services.billing.hold_variation_percent', 30);
        $minStudents = (int) config('services.billing.hold_min_student_difference', 3);

        if ($variationPercent >= $minVariation && $studentDifference >= $minStudents) {
            return [sprintf(
                'Variação de %s%% em relação ao mês anterior (%s → %s) e diferença de %d aluno(s) ativo(s) (%d → %d).',
                number_format($variationPercent, 1, ',', '.'),
                Money::format($previousCents),
                Money::format($totalCents),
                $studentDifference,
                $previousActiveCount,
                $activeCount,
            )];
        }

        return [];
    }
}
