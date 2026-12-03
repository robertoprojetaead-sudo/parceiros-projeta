<?php

namespace App\Services\Charges;

use App\Models\Charge;
use App\Services\Billing\Money;

/**
 * Descrição do boleto no Asaas: só rótulos fixos e números (cursos, turmas,
 * alunos, valores), sem nome de curso, turma ou aluno — o detalhe por nome
 * vai no relatório em PDF anexado ao e-mail. Cursos e turmas aparecem pelo
 * código interno. Sempre abaixo do limite de 500 caracteres do Asaas.
 */
class AsaasDescription
{
    public const MAX_LENGTH = 500;

    /**
     * Boleto mensal consolidado da instituição (requer `items` carregado).
     */
    public static function monthly(Charge $charge): string
    {
        $items = $charge->items;

        $parts = [
            'Comp '.$charge->reference_month?->format('m/Y'),
            'Cursos '.$items->pluck('course_id')->unique()->count(),
            'Turmas '.$items->count(),
            'Ativos '.$items->sum('active_count'),
            'Entradas '.$items->sum('entries_count'),
            'Saidas '.$items->sum('exits_count'),
            'Trancados '.$items->sum('on_hold_exits_count'),
            'Parcela '.self::number($items->sum(fn ($item): int => Money::toCents($item->installment_amount))),
            'Acerto '.self::number(Money::toCents($charge->settlement_amount)),
            'Total '.self::number(Money::toCents($charge->charged_value)),
        ];

        return self::limit(implode(' | ', $parts));
    }

    /**
     * Cobrança única (à vista), de um aluno ou de um lote da mesma turma.
     */
    public static function single(int $courseId, ?int $schoolClassId, int $students, int $perStudentCents, int $totalCents): string
    {
        $parts = array_filter([
            'Curso '.$courseId,
            $schoolClassId !== null ? 'Turma '.$schoolClassId : null,
            'Alunos '.$students,
            'Valor/aluno '.self::number($perStudentCents),
            'Total '.self::number($totalCents),
        ]);

        return self::limit(implode(' | ', $parts));
    }

    /** 1234,56 → "1.234,56", sem "R$". */
    private static function number(int $cents): string
    {
        return number_format($cents / 100, 2, ',', '.');
    }

    private static function limit(string $description): string
    {
        return mb_substr($description, 0, self::MAX_LENGTH);
    }
}
