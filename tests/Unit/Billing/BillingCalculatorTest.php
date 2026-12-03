<?php

use App\Services\Billing\BillingCalculator;
use App\Services\Billing\Money;

/*
|--------------------------------------------------------------------------
| Simulador da turma, mês a mês, usando só o núcleo de cálculo.
| Devolve os boletos (centavos), o acerto e o pago por matrícula (frações).
|--------------------------------------------------------------------------
*/
function simulateClass(int $perStudentCents, int $duration, array $activeByMonth, array $concluding): array
{
    $paid = [];
    $bills = [];
    foreach ($activeByMonth as $month => $ids) {
        $installment = BillingCalculator::monthlyInstallment($perStudentCents, $duration, count($ids));
        foreach (BillingCalculator::splitInstallment($installment, $ids) as $id => $share) {
            $paid[$id] = ($paid[$id] ?? 0) + $share;
        }
        $bills[$month] = $installment;
    }
    $settlement = BillingCalculator::finalSettlement(
        $perStudentCents,
        array_intersect_key($paid, array_flip($concluding))
    );
    foreach ($settlement['shares'] as $id => $share) {
        $paid[$id] += $share;
    }
    $bills[array_key_last($bills)] += $settlement['total_cents'];

    return ['bills' => $bills, 'settlement' => $settlement['total_cents'], 'paid' => $paid];
}

/** Cenário da especificação: 10 alunos, 2 saem em fev, 3 entram em mar, 12 meses, R$ 250. */
function specScenario(): array
{
    $originals = range(1, 10);
    $stayed = range(3, 10);              // 1 e 2 evadem em fevereiro (pagam só janeiro)
    $newcomers = [11, 12, 13];           // entram em março
    $months = [1 => $originals, 2 => $stayed];
    for ($m = 3; $m <= 12; $m++) {
        $months[$m] = array_merge($stayed, $newcomers);
    }

    return simulateClass(25000, 12, $months, array_merge($stayed, $newcomers));
}

describe('valor por aluno', function () {
    it('é preço × percentual', function () {
        expect(BillingCalculator::amountPerStudent(Money::toCents('2.500,00'), 10))->toBe(25000);
        expect(BillingCalculator::amountPerStudent(Money::toCents('1999.90'), '12.5'))->toBe(24999); // 249,9875 → 249,99
    });
});

describe('parcela mensal (cálculo atual mantido)', function () {
    it('é valor por aluno ÷ duração × ativos, arredondada no total', function () {
        expect(BillingCalculator::monthlyInstallment(25000, 12, 10))->toBe(20833); // 208,33
        expect(BillingCalculator::monthlyInstallment(25000, 12, 8))->toBe(16667);  // 166,67
        expect(BillingCalculator::monthlyInstallment(25000, 12, 11))->toBe(22917); // 229,17 (não 11 × 20,83)
    });

    it('é zero sem alunos ativos', function () {
        expect(BillingCalculator::monthlyInstallment(25000, 12, 0))->toBe(0);
    });

    it('recusa turma sem duração', function () {
        BillingCalculator::monthlyInstallment(25000, 0, 10);
    })->throws(InvalidArgumentException::class);

    it('reparte a parcela entre os alunos sem perder fração', function () {
        $shares = BillingCalculator::splitInstallment(22917, range(1, 11));
        expect(array_sum($shares))->toBe(22917 * 100)
            ->and(max($shares) - min($shares))->toBeLessThanOrEqual(1);
    });
});

describe('cenário da especificação', function () {
    it('fecha o total em R$ 2.791,67', function () {
        $r = specScenario();
        expect(array_sum($r['bills']))->toBe(279167);
    });

    it('gera os boletos mensais da especificação', function () {
        $b = specScenario()['bills'];
        expect($b[1])->toBe(20833)
            ->and($b[2])->toBe(16667);
        foreach (range(3, 11) as $m) {
            expect($b[$m])->toBe(22917);
        }
    });

    it('cobra no último boleto 229,17 + acerto de 124,97 (o acerto absorve os 3 centavos)', function () {
        $r = specScenario();
        expect($r['settlement'])->toBe(12497)
            ->and($r['bills'][12])->toBe(35414);
    });

    it('deixa cada concluinte com exatamente R$ 250,00 (± resíduo < 1 centavo)', function () {
        $paid = specScenario()['paid'];
        foreach (range(3, 13) as $id) {
            expect(abs($paid[$id] - 250_0000))->toBeLessThan(100);
        }
        // a soma dos 11 concluintes difere de 11 × R$ 250 por menos de 1 centavo (o acerto é inteiro em centavos)
        expect(abs(array_sum(array_intersect_key($paid, array_flip(range(3, 13)))) - 11 * 250_0000))->toBeLessThan(100);
    });

    it('não devolve nada aos desistentes (R$ 41,67 pagos pelos 2)', function () {
        $paid = specScenario()['paid'];
        expect(Money::divRound($paid[1] + $paid[2], 100))->toBe(4167);
    });
});

describe('acerto final e arredondamento', function () {
    it('cobra integral menos o já pago, por concluinte', function () {
        $r = BillingCalculator::finalSettlement(25000, [1 => 200_0000, 2 => 250_0000]);
        expect($r['total_cents'])->toBe(5000)
            ->and($r['shares'])->toBe([1 => 50_0000, 2 => 0]);
    });

    it('arredonda o acerto em centavos e as partes somam exatamente o total', function () {
        // 3 alunos devendo 41,6667 cada → 125,0001 → R$ 125,00
        $r = BillingCalculator::finalSettlement(25000, [1 => 208_3333, 2 => 208_3333, 3 => 208_3333]);
        expect($r['total_cents'])->toBe(12500)
            ->and(array_sum($r['shares']))->toBe(12500 * 100);
    });

    it('aceita resíduo negativo de arredondamento menor que 1 centavo', function () {
        $r = BillingCalculator::finalSettlement(25000, [1 => 250_0031, 2 => 200_0000]);
        expect($r['total_cents'])->toBe(5000);
    });

    it('não cobra negativo nem estorna quando as parcelas passaram do integral', function () {
        $r = BillingCalculator::finalSettlement(25000, [1 => 250_0300, 2 => 250_0000]);
        expect($r['total_cents'])->toBe(0)
            ->and($r['shares'])->toBe([1 => 0, 2 => 0])
            ->and($r['rounding_credit_cents'])->toBe(3);
    });

    it('é zero quando todos já quitaram', function () {
        expect(BillingCalculator::finalSettlement(25000, [1 => 250_0000])['total_cents'])->toBe(0);
    });

    it('fecha exato em qualquer duração e movimentação (propriedade)', function () {
        mt_srand(42);
        for ($run = 0; $run < 200; $run++) {
            $duration = mt_rand(1, 36);
            $per = mt_rand(1000, 500000);
            $students = range(1, mt_rand(1, 40));
            $start = [];
            $end = [];
            foreach ($students as $s) {
                $start[$s] = mt_rand(1, $duration);
                $end[$s] = mt_rand(0, 3) === 0 ? mt_rand($start[$s], $duration) : $duration; // ~25% evadem
            }
            $months = [];
            for ($m = 1; $m <= $duration; $m++) {
                $months[$m] = array_values(array_filter($students, fn ($s) => $start[$s] <= $m && $m <= $end[$s]));
            }
            $concluding = array_values(array_filter($students, fn ($s) => $end[$s] === $duration));
            $months = array_filter($months, fn ($ids) => $ids !== []) ?: [1 => []];
            $r = simulateClass($per, $duration, $months, $concluding);

            $dropoutPaid = array_sum(array_diff_key($r['paid'], array_flip($concluding)));
            $concludingPaid = array_sum(array_intersect_key($r['paid'], array_flip($concluding)));
            // cada boleto é inteiro em centavos e o total bate com o que os alunos pagaram
            expect(array_sum($r['bills']) * 100)->toBe($dropoutPaid + $concludingPaid);
            if ($concluding === []) {
                continue;
            }
            $full = count($concluding) * $per * 100;
            // nunca cobra menos que o integral (tolerância de meio centavo do arredondamento do acerto)
            expect($concludingPaid)->toBeGreaterThanOrEqual($full - 50);
            // e o excesso só existe como resíduo das parcelas (máx. meio centavo por mês)
            expect($concludingPaid - $full)->toBeLessThanOrEqual(max(50, $duration * 50));
            // cada concluinte, individualmente, fica no integral a menos do mesmo resíduo
            foreach ($concluding as $s) {
                expect($r['paid'][$s])->toBeGreaterThanOrEqual($per * 100 - $duration * 50 - 100);
            }
        }
    });
});

describe('saldo em aberto (trava do certificado)', function () {
    it('fica em aberto com a última parcela paga enquanto falta o acerto', function () {
        // aluno que entrou em março: pagou 10 parcelas (≈ R$ 208,34), falta o acerto
        expect(Money::divRound(BillingCalculator::openBalance(25000, 208_3364), 100))->toBe(4166);
    });

    it('zera quando o valor integral está pago (inclusive acerto)', function () {
        $paid = specScenario()['paid'];
        foreach (range(3, 13) as $id) {
            expect(BillingCalculator::openBalance(25000, $paid[$id]))->toBe(0);
        }
    });

    it('fica em aberto sem nenhum pagamento', function () {
        expect(BillingCalculator::openBalance(25000, 0))->toBe(250_0000);
    });

    it('fica em aberto com 1 centavo faltando', function () {
        expect(BillingCalculator::openBalance(25000, 249_9900))->toBeGreaterThan(0);
    });

    it('trata resíduo menor que meio centavo como quitado', function () {
        expect(BillingCalculator::openBalance(25000, 249_9951))->toBe(0);
    });
});
