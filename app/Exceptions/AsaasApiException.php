<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Lançada quando a API do Asaas responde com erro — a mensagem já vem pronta
 * para exibição (toast), montada a partir do corpo de erro retornado.
 */
class AsaasApiException extends RuntimeException {}
