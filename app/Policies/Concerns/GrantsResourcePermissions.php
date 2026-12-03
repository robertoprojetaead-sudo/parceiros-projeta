<?php

namespace App\Policies\Concerns;

use App\Models\User;

/**
 * Cada recurso do dossiê usa só duas permissões — `{recurso}.view` para
 * leitura e `{recurso}.manage` para escrita (RolePermissionSeeder sempre
 * concede as duas juntas a quem tem manage). Toda Policy de domínio é essa
 * mesma tradução, variando só o prefixo do recurso.
 */
trait GrantsResourcePermissions
{
    abstract protected function permission(): string;

    public function viewAny(User $user): bool
    {
        return $user->can("{$this->permission()}.view");
    }

    public function view(User $user, mixed $model = null): bool
    {
        return $user->can("{$this->permission()}.view");
    }

    public function create(User $user): bool
    {
        return $user->can("{$this->permission()}.manage");
    }

    public function update(User $user, mixed $model = null): bool
    {
        return $user->can("{$this->permission()}.manage");
    }

    public function delete(User $user, mixed $model = null): bool
    {
        return $user->can("{$this->permission()}.manage");
    }
}
