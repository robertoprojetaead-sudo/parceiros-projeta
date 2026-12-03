<?php

namespace App\Policies;

use App\Models\Charge;
use App\Models\User;
use App\Policies\Concerns\GrantsResourcePermissions;

class ChargePolicy
{
    use GrantsResourcePermissions;

    protected function permission(): string
    {
        return 'charges';
    }

    /**
     * Dossiê: paga/cancelada são estados finais no Asaas — sem edição, mesmo
     * para quem tem `charges.manage`.
     */
    public function update(User $user, Charge $charge): bool
    {
        return $user->can('charges.manage') && $charge->asaas_status->canEdit();
    }

    /**
     * Dossiê: o Asaas não permite cancelar uma cobrança já paga.
     */
    public function delete(User $user, Charge $charge): bool
    {
        return $user->can('charges.manage') && $charge->asaas_status->canCancel();
    }
}
