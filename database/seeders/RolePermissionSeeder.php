<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Matriz de RBAC do dossiê — 4 papéis internos, sem multi-tenant. Cada recurso
 * vira um par de permissões `{recurso}.view` / `{recurso}.manage`; `manage`
 * sempre inclui `view` (não faz sentido gerenciar o que não se pode ver).
 */
class RolePermissionSeeder extends Seeder
{
    /**
     * @var list<string>
     */
    private const RESOURCES = [
        'partners',
        'courses',
        'classes',
        'students',
        'certificates',
        'charges',
    ];

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::RESOURCES as $resource) {
            Permission::firstOrCreate(['name' => "{$resource}.view"]);
            Permission::firstOrCreate(['name' => "{$resource}.manage"]);
        }

        Permission::firstOrCreate(['name' => 'users.manage']);
        Permission::firstOrCreate(['name' => 'integrations.manage']);

        $administrador = Role::firstOrCreate(['name' => 'Administrador']);
        $administrador->syncPermissions(Permission::all());

        $operacional = Role::firstOrCreate(['name' => 'Operacional']);
        $operacional->syncPermissions([
            'partners.view',
            'courses.view',
            'classes.view', 'classes.manage',
            'students.view', 'students.manage',
            'certificates.view', 'certificates.manage',
        ]);

        $financeiro = Role::firstOrCreate(['name' => 'Financeiro']);
        $financeiro->syncPermissions([
            'partners.view',
            'courses.view',
            'classes.view',
            'certificates.view',
            'charges.view', 'charges.manage',
        ]);

        $consulta = Role::firstOrCreate(['name' => 'Consulta']);
        $consulta->syncPermissions([
            'partners.view',
            'courses.view',
            'classes.view',
            'students.view',
            'certificates.view',
            'charges.view',
        ]);
    }
}
