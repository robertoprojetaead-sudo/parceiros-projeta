<?php

namespace App\Exceptions;

use App\Models\Charge;
use RuntimeException;

/**
 * Lançada ao tentar fechar uma competência mensal que já tem boleto da
 * instituição (ou cobrança antiga por turma) — seja por ação manual ou pelo
 * fechamento automático (App\Console\Commands\CloseMonthlyCompetencies).
 * Traz o boleto existente, quando conhecido, para a mensagem de erro.
 */
class MonthlyChargeAlreadyClosedException extends RuntimeException
{
    public function __construct(public readonly ?Charge $existingCharge = null)
    {
        parent::__construct('Competência já fechada para a instituição.');
    }
}
