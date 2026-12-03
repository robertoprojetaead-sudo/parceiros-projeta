<?php

use App\Enums\PartnerStatus;
use App\Enums\SchoolClassStatus;
use App\Models\Certificate;
use App\Models\Charge;
use App\Models\Enrollment;
use App\Models\Partner;
use App\Models\SchoolClass;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;

test('guests are redirected to the login page', function () {
    $this->get(route('dashboard'))->assertRedirect(route('login'));
});

test('authenticated users can visit the dashboard', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->get(route('dashboard'))->assertOk();
});

test('dashboard shows stat cards and active partners and school classes', function () {
    $this->seed(RolePermissionSeeder::class);
    $user = userWithRole('Administrador');

    Certificate::factory()->issued()->create();
    Certificate::factory()->create();

    Charge::factory()->create();
    Charge::factory()->overdue()->create();
    Charge::factory()->paid()->create();

    SchoolClass::factory()->create();
    Partner::factory()->inactive()->create();

    // Criados por último para garantir que fiquem no topo da lista (a
    // dashboard ordena por updated_at desc e mostra só os mais recentes) —
    // outras factories acima criam parceiros/turmas incidentalmente.
    $activeClass = SchoolClass::factory()->inProgress()->create();
    $activePartner = Partner::factory()->create();
    Enrollment::factory()->create(['school_class_id' => $activeClass->id]);

    // Contadores como "parceiros ativos" nascem incidentalmente de outras
    // factories (Course::factory() sempre traz um Partner junto) — a
    // expectativa é calculada a partir do banco, não fixada de antemão.
    $expectedActivePartners = Partner::query()->where('status', PartnerStatus::Active)->count();
    $expectedActiveClasses = SchoolClass::query()->where('status', SchoolClassStatus::InProgress)->count();

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Dashboard')
            ->where('stats.certificatesIssuedThisMonth', 1)
            ->where('stats.pendingCharges.count', 1)
            ->where('stats.overdueChargesCount', 1)
            ->where('stats.activePartnersCount', $expectedActivePartners)
            ->where('stats.activeSchoolClassesCount', $expectedActiveClasses)
            ->where(
                'activePartners',
                fn ($partners) => collect($partners)->pluck('id')->contains($activePartner->id),
            )
            ->where(
                'activeSchoolClasses',
                fn ($classes) => collect($classes)->pluck('id')->contains($activeClass->id),
            ));
});
