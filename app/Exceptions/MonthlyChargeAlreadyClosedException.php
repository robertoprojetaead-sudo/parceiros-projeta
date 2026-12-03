<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Lançada ao tentar fechar uma competência mensal que já tem cobrança
 * gerada para a mesma turma — seja por ação manual ou pelo fechamento
 * automático (App\Console\Commands\CloseMonthlyCompetencies).
 */
class MonthlyChargeAlreadyClosedException extends RuntimeException {}
