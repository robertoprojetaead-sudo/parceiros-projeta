<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Provisiona (ou atualiza) o Administrador inicial de uma instância nova a
 * partir de credenciais lidas do ambiente — nunca em texto plano no
 * repositório. Não é chamado pelo `DatabaseSeeder` (que é só para
 * desenvolvimento/teste); roda-se isoladamente em produção:
 *
 *   ADMIN_NAME=... ADMIN_EMAIL=... ADMIN_PASSWORD=... \
 *     php artisan db:seed --class=AdminUserSeeder --force
 *
 * Idempotente: pode ser rodado de novo com segurança (atualiza em vez de
 * duplicar) caso a senha precise ser trocada por este caminho.
 */
class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $email = config('admin.email');
        $password = config('admin.password');

        if (! $email || ! $password) {
            $this->command->error('Defina ADMIN_EMAIL e ADMIN_PASSWORD no ambiente antes de rodar este seeder.');

            return;
        }

        $this->call(RolePermissionSeeder::class);

        $admin = User::updateOrCreate(
            ['email' => $email],
            [
                'name' => config('admin.name', 'Administrador'),
                'password' => $password,
                'email_verified_at' => now(),
                'is_active' => true,
            ]
        );

        $admin->syncRoles(['Administrador']);

        $this->command->info("Administrador \"{$admin->email}\" pronto.");
    }
}
