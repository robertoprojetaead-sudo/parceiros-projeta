<?php

namespace App\Services\Billing;

use InvalidArgumentException;

/**
 * Núcleo puro (sem banco) do cálculo financeiro da cobrança mensal.
 *
 *  - valor por aluno      = valor do curso × percentual (centavos, arredondado)
 *  - parcela da turma     = valor por aluno ÷ duração × ativos, arredondada no
 *                           total da linha (11 alunos × R$ 250 ÷ 12 = R$ 229,17)
 *  - parte de cada aluno  = parcela ÷ ativos, em frações de 1/10000 de real,
 *                           sem perda: as partes somam exatamente a parcela
 *  - acerto final         = Σ (valor por aluno − já cobrado do aluno) dos que
 *                           vão receber certificado, arredondado em centavos
 *                           na linha da turma. O acerto absorve os centavos.
 *  - evadido/trancado     = não entra no acerto; o que pagou não é devolvido.
 */
final class BillingCalculator
{
    /** Valor do curso (centavos) × percentual ("10", "12.50") → centavos por aluno. */
    public static function amountPerStudent(int $courseValueCents, string|int|float $percentage): int
    {
        $percentageFractions = Money::decimalToFractions((string) $percentage);

        return Money::divRound($courseValueCents * $percentageFractions, 100 * 10000);
    }

    /** Parcela mensal da turma, em centavos. */
    public static function monthlyInstallment(int $amountPerStudentCents, int $durationMonths, int $activeCount): int
    {
        if ($durationMonths <= 0) {
            throw new InvalidArgumentException('Turma sem duração: não é possível calcular a parcela.');
        }

        if ($activeCount <= 0) {
            return 0;
        }

        return Money::divRound($amountPerStudentCents * $activeCount, $durationMonths);
    }

    /**
     * Reparte a parcela (centavos) entre os alunos, em frações. A soma das
     * partes é exatamente a parcela.
     *
     * @param  list<int>  $enrollmentIds
     * @return array<int, int> enrollment_id => frações
     */
    public static function splitInstallment(int $installmentCents, array $enrollmentIds): array
    {
        if ($enrollmentIds === []) {
            return [];
        }

        return Money::allocate(
            $installmentCents * Money::FRACTIONS_PER_CENT,
            array_fill_keys($enrollmentIds, 1),
        );
    }

    /**
     * Acerto final da turma.
     *
     * @param  array<int, int>  $billedByEnrollment  enrollment_id => frações já cobradas (parcelas, incluindo a do mês)
     * @return array{total_cents: int, shares: array<int, int>, rounding_credit_cents: int}
     *                                                                                      total_cents: valor do acerto na linha da turma;
     *                                                                                      shares: parte de cada aluno no acerto (frações), somando exatamente total_cents;
     *                                                                                      rounding_credit_cents: centavos cobrados a mais pelas parcelas arredondadas (sem estorno).
     */
    public static function finalSettlement(int $amountPerStudentCents, array $billedByEnrollment): array
    {
        $full = $amountPerStudentCents * Money::FRACTIONS_PER_CENT;
        $owed = [];

        foreach ($billedByEnrollment as $enrollmentId => $billed) {
            // Negativo = resíduo de arredondamento das parcelas: compensa dentro
            // da própria linha de acerto, nunca vira estorno.
            $owed[$enrollmentId] = $full - $billed;
        }

        $totalFractions = array_sum($owed);
        $totalCents = Money::divRound($totalFractions, Money::FRACTIONS_PER_CENT);

        if ($totalCents <= 0) {
            return [
                'total_cents' => 0,
                'shares' => array_map(fn () => 0, $owed),
                'rounding_credit_cents' => -$totalCents,
            ];
        }

        $shares = $owed;
        $delta = $totalCents * Money::FRACTIONS_PER_CENT - $totalFractions;

        if ($delta !== 0) {
            $adjustments = Money::allocate(abs($delta), array_fill_keys(array_keys($shares), 1));

            foreach ($adjustments as $enrollmentId => $adjustment) {
                $shares[$enrollmentId] += $delta > 0 ? $adjustment : -$adjustment;
            }
        }

        return ['total_cents' => $totalCents, 'shares' => $shares, 'rounding_credit_cents' => 0];
    }

    /**
     * Saldo em aberto de um aluno, em frações: valor integral − pago. Resíduo
     * menor que meio centavo conta como quitado.
     */
    public static function openBalance(int $amountPerStudentCents, int $paidFractions): int
    {
        $balance = $amountPerStudentCents * Money::FRACTIONS_PER_CENT - $paidFractions;

        return $balance < Money::FRACTIONS_PER_CENT / 2 ? 0 : $balance;
    }
}
