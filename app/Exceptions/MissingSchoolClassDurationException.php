<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Lançada ao tentar fechar a competência mensal de uma turma cujo curso é
 * Mensal mas que ainda não tem `duration_months` configurado — sem isso não
 * há como dividir o valor total de certificação em parcelas.
 */
class MissingSchoolClassDurationException extends RuntimeException {}
