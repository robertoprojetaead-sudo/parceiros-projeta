<?php

namespace App\Policies;

use App\Policies\Concerns\GrantsResourcePermissions;

/**
 * Catálogo aberto — segmento é um atributo de Parceiro, então usa a mesma
 * permissão (ver CourseTypePolicy/BillingModalityPolicy para o mesmo padrão
 * com Course).
 */
class SegmentPolicy
{
    use GrantsResourcePermissions;

    protected function permission(): string
    {
        return 'partners';
    }
}
