<?php

namespace App\Policies;

use App\Models\User;

/**
 * "Usuários e papéis" só existe para o Administrador — nem leitura para os
 * demais papéis (dossiê §9), por isso uma única permissão (`users.manage`)
 * cobre tudo, sem o par view/manage que `GrantsResourcePermissions` assume.
 */
class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('users.manage');
    }

    public function create(User $user): bool
    {
        return $user->can('users.manage');
    }

    public function update(User $user, User $model): bool
    {
        return $user->can('users.manage');
    }
}
