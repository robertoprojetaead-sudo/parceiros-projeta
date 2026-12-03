<?php

use App\Models\Certificate;
use App\Models\Charge;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Partner;
use App\Models\SchoolClass;
use App\Models\Student;
use Database\Seeders\RolePermissionSeeder;

/**
 * Cobre a matriz de RBAC do dossiê (seção 9) via App\Policies — cada teste
 * corresponde a uma linha/coluna da tabela "Área × Papel".
 */
beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

test('administrador manages every domain resource plus users and integrations', function () {
    $user = userWithRole('Administrador');

    expect($user->can('create', Partner::class))->toBeTrue()
        ->and($user->can('create', Course::class))->toBeTrue()
        ->and($user->can('create', SchoolClass::class))->toBeTrue()
        ->and($user->can('create', Student::class))->toBeTrue()
        ->and($user->can('create', Enrollment::class))->toBeTrue()
        ->and($user->can('create', Certificate::class))->toBeTrue()
        ->and($user->can('create', Charge::class))->toBeTrue()
        ->and($user->can('users.manage'))->toBeTrue()
        ->and($user->can('integrations.manage'))->toBeTrue();
});

test('operacional manages classes, students and certificates but only reads partners, courses and charges', function () {
    $user = userWithRole('Operacional');

    expect($user->can('viewAny', Partner::class))->toBeTrue()
        ->and($user->can('create', Partner::class))->toBeFalse()
        ->and($user->can('viewAny', Course::class))->toBeTrue()
        ->and($user->can('create', Course::class))->toBeFalse()
        ->and($user->can('create', SchoolClass::class))->toBeTrue()
        ->and($user->can('create', Student::class))->toBeTrue()
        ->and($user->can('create', Enrollment::class))->toBeTrue()
        ->and($user->can('create', Certificate::class))->toBeTrue()
        ->and($user->can('viewAny', Charge::class))->toBeFalse()
        ->and($user->can('create', Charge::class))->toBeFalse();
});

test('financeiro manages charges but only reads courses and classes and has no access to students', function () {
    $user = userWithRole('Financeiro');

    expect($user->can('viewAny', Partner::class))->toBeTrue()
        ->and($user->can('create', Partner::class))->toBeFalse()
        ->and($user->can('viewAny', SchoolClass::class))->toBeTrue()
        ->and($user->can('create', SchoolClass::class))->toBeFalse()
        ->and($user->can('viewAny', Student::class))->toBeFalse()
        ->and($user->can('create', Student::class))->toBeFalse()
        ->and($user->can('viewAny', Certificate::class))->toBeTrue()
        ->and($user->can('create', Certificate::class))->toBeFalse()
        ->and($user->can('create', Charge::class))->toBeTrue();
});

test('consulta only reads across every resource it has access to', function () {
    $user = userWithRole('Consulta');

    expect($user->can('viewAny', Partner::class))->toBeTrue()
        ->and($user->can('create', Partner::class))->toBeFalse()
        ->and($user->can('viewAny', Course::class))->toBeTrue()
        ->and($user->can('create', Course::class))->toBeFalse()
        ->and($user->can('viewAny', SchoolClass::class))->toBeTrue()
        ->and($user->can('create', SchoolClass::class))->toBeFalse()
        ->and($user->can('viewAny', Student::class))->toBeTrue()
        ->and($user->can('create', Student::class))->toBeFalse()
        ->and($user->can('viewAny', Certificate::class))->toBeTrue()
        ->and($user->can('create', Certificate::class))->toBeFalse()
        ->and($user->can('viewAny', Charge::class))->toBeTrue()
        ->and($user->can('create', Charge::class))->toBeFalse();
});

test('a pending or overdue charge can be edited and cancelled by financeiro', function () {
    $user = userWithRole('Financeiro');
    $charge = Charge::factory()->create();

    expect($user->can('update', $charge))->toBeTrue()
        ->and($user->can('delete', $charge))->toBeTrue();

    $charge->refresh();
    $overdue = Charge::factory()->overdue()->create();

    expect($user->can('update', $overdue))->toBeTrue()
        ->and($user->can('delete', $overdue))->toBeTrue();
});

test('a paid or cancelled charge cannot be edited or cancelled, even by financeiro', function () {
    $user = userWithRole('Financeiro');

    $paid = Charge::factory()->paid()->create();
    $cancelled = Charge::factory()->cancelled()->create();

    expect($user->can('update', $paid))->toBeFalse()
        ->and($user->can('delete', $paid))->toBeFalse()
        ->and($user->can('update', $cancelled))->toBeFalse()
        ->and($user->can('delete', $cancelled))->toBeFalse();
});
