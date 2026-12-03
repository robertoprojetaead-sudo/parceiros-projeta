<?php

namespace App\Policies;

use App\Policies\Concerns\GrantsResourcePermissions;

/**
 * Dossiê trata "Alunos e matrículas" como uma única linha de RBAC, então
 * Enrollment usa a mesma permissão de Student.
 */
class EnrollmentPolicy
{
    use GrantsResourcePermissions;

    protected function permission(): string
    {
        return 'students';
    }
}
