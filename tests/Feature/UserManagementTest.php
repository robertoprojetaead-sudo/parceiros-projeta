<?php

use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

test('guests are redirected to the login page', function () {
    $this->get(route('users.index'))->assertRedirect(route('login'));
});

test('administrador can list, search and create users', function () {
    Notification::fake();

    $admin = userWithRole('Administrador');
    User::factory()->create(['name' => 'Ana Operacional'])->assignRole('Operacional');
    User::factory()->create(['name' => 'Bruno Financeiro'])->assignRole('Financeiro');

    $this->actingAs($admin)
        ->get(route('users.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('users/Index')
            ->has('users.data', 3));

    $this->actingAs($admin)
        ->get(route('users.index', ['q' => 'Ana']))
        ->assertInertia(fn ($page) => $page->has('users.data', 1));

    $this->actingAs($admin)
        ->from(route('users.index'))
        ->post(route('users.store'), [
            'name' => 'Nova Pessoa',
            'email' => 'nova@projetaead.com.br',
            'role' => 'Consulta',
        ])
        ->assertRedirect(route('users.index'));

    $newUser = User::where('email', 'nova@projetaead.com.br')->first();

    expect($newUser)->not->toBeNull();
    expect($newUser->hasRole('Consulta'))->toBeTrue();
    expect($newUser->is_active)->toBeTrue();

    Notification::assertSentTo($newUser, ResetPasswordNotification::class);
});

test('email must be unique', function () {
    $admin = userWithRole('Administrador');
    User::factory()->create(['email' => 'duplicado@projetaead.com.br']);

    $this->actingAs($admin)
        ->post(route('users.store'), [
            'name' => 'Duplicado',
            'email' => 'duplicado@projetaead.com.br',
            'role' => 'Consulta',
        ])
        ->assertSessionHasErrors('email');
});

test('administrador can update another user', function () {
    $admin = userWithRole('Administrador');
    $target = User::factory()->create(['name' => 'Nome antigo']);
    $target->assignRole('Consulta');

    $this->actingAs($admin)
        ->from(route('users.index'))
        ->put(route('users.update', $target), [
            'name' => 'Nome novo',
            'email' => $target->email,
            'role' => 'Financeiro',
            'is_active' => false,
        ])
        ->assertRedirect(route('users.index'));

    $target->refresh();

    expect($target->name)->toBe('Nome novo');
    expect($target->hasRole('Financeiro'))->toBeTrue();
    expect($target->is_active)->toBeFalse();
});

test('administrador cannot edit their own row', function () {
    $admin = userWithRole('Administrador');

    $this->actingAs($admin)
        ->put(route('users.update', $admin), [
            'name' => $admin->name,
            'email' => $admin->email,
            'role' => 'Administrador',
            'is_active' => true,
        ])
        ->assertForbidden();
});

test('a deactivated user is logged out on their next request', function () {
    $user = userWithRole('Consulta');

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk();

    $user->update(['is_active' => false]);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertRedirect(route('login'));

    $this->assertGuest();
});

test('non-administrador roles have no access to user management', function () {
    foreach (['Operacional', 'Financeiro', 'Consulta'] as $role) {
        $user = userWithRole($role);
        $target = User::factory()->create();

        $this->actingAs($user)->get(route('users.index'))->assertForbidden();
        $this->actingAs($user)->post(route('users.store'), [])->assertForbidden();
        $this->actingAs($user)->put(route('users.update', $target), [])->assertForbidden();
    }
});
