<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Lançada ao tentar fechar competência mensal de uma turma cujo curso não
 * está configurado com modalidade de cobrança Mensal.
 */
class InvalidBillingModalityException extends RuntimeException {}
