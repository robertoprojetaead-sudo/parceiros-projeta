<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Lançada ao tentar fechar uma competência mensal para uma turma sem
 * nenhuma matrícula elegível (Ativa/Concluinte — ver
 * Enrollment::scopeRelevantForCompletion()) naquele momento — não há
 * quantidade de alunos para calcular a parcela.
 */
class NoBillableEnrollmentsException extends RuntimeException {}
