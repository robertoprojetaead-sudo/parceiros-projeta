<?php

namespace App\Policies;

use App\Policies\Concerns\GrantsResourcePermissions;

/**
 * Catálogo aberto — dossiê trata "Cursos / tipos / modalidades" como uma
 * única linha de RBAC, então usa a mesma permissão de Course.
 */
class BillingModalityPolicy
{
    use GrantsResourcePermissions;

    protected function permission(): string
    {
        return 'courses';
    }
}
