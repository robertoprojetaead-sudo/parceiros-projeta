<?php

use App\Enums\ChargeAsaasStatus;
use App\Enums\EnrollmentStatus;
use App\Models\Partner;
use App\Models\SchoolClass;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;

/**
 * Fase 2 — página de Relatórios: filtros por instituição, curso,
 * competência e situação, visão por turma e por aluno, exportação CSV e PDF.
 */
beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    Mail::fake();
    fakeAsaasForBilling();
    userWithRole('Financeiro');

    $this->partnerA = Partner::factory()->create(['name' => 'Instituto Alfa']);
    $this->partnerB = Partner::factory()->create(['name' => 'Colégio Beta']);
    $this->classA = SchoolClass::factory()->inProgress()->withDuration(12)->create([
        'course_id' => monthlyCourse($this->partnerA)->id,
        'start_date' => '2027-01-01',
    ]);
    $this->classB = SchoolClass::factory()->inProgress()->withDuration(10)->create([
        'course_id' => monthlyCourse($this->partnerB, 1000, 10)->id,
        'start_date' => '2027-01-01',
    ]);

    $this->students = collect(range(1, 4))->map(fn () => enroll($this->classA, '2027-01-04'));
    enroll($this->classB, '2027-01-04');
    closeCompetence('2027-01');
    consolidatedCharge($this->partnerA, '2027-01')->update(['asaas_status' => ChargeAsaasStatus::Paid]);

    changeStatus($this->students[0], EnrollmentStatus::OnHold, '2027-02-15');
    closeCompetence('2027-02');
});

afterEach(function () {
    Carbon::setTestNow();
});

test('consulta can see the report by class with totals', function () {
    $this->actingAs(userWithRole('Consulta'))
        ->get(route('reports.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('reports/Index')
            ->has('rows.data', 4)
            ->where('totals.charges', 4)
            // A: 4 × 250 ÷ 12 = 83,33 (jan, pago) e 3 × 250 ÷ 12 = 62,50 (fev); B: 10,00 × 2.
            ->where('totals.amount_cents', 8333 + 6250 + 1000 + 1000)
            ->where('totals.paid_cents', 8333)
            ->where('totals.open_cents', 6250 + 2000)
            ->where('totals.held_count', 0));
});

test('the report filters by institution, course, competence and status', function () {
    $user = userWithRole('Financeiro');

    $this->actingAs($user)
        ->get(route('reports.index', ['partner_id' => $this->partnerA->id, 'from' => '2027-02', 'to' => '2027-02']))
        ->assertInertia(fn ($page) => $page
            ->has('rows.data', 1)
            ->where('rows.data.0.partner', 'Instituto Alfa')
            ->where('rows.data.0.competence', '02/2027')
            ->where('rows.data.0.active_count', 3)
            ->where('rows.data.0.exits_count', 1)
            ->where('rows.data.0.on_hold_exits_count', 1));

    $this->actingAs($user)
        ->get(route('reports.index', ['course_id' => $this->classB->course_id]))
        ->assertInertia(fn ($page) => $page->has('rows.data', 2)->where('rows.data.0.partner', 'Colégio Beta'));

    $this->actingAs($user)
        ->get(route('reports.index', ['status' => 'paid']))
        ->assertInertia(fn ($page) => $page->has('rows.data', 1)->where('rows.data.0.status', 'paid'));

    $this->actingAs($user)
        ->get(route('reports.index', ['from' => '2027-03', 'to' => '2027-01']))
        ->assertSessionHasErrors('to');
});

test('the report by student shows the per student value, payment and balance', function () {
    $this->actingAs(userWithRole('Financeiro'))
        ->get(route('reports.index', ['tab' => 'students', 'partner_id' => $this->partnerA->id]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('filters.tab', 'students')
            // 4 alunos em janeiro + 3 em fevereiro (o trancado sai).
            ->has('rows.data', 7)
            ->where('rows.data.0.per_student_cents', 25000)
            ->where('rows.data.0.paid_cents', 2083)
            ->where('rows.data.0.balance_cents', 22917));
});

test('the report exports CSV for Excel and PDF', function () {
    $user = userWithRole('Financeiro');

    $response = $this->actingAs($user)->get(route('reports.export', ['format' => 'csv', 'partner_id' => $this->partnerA->id]));
    $response->assertOk()->assertDownload();
    $csv = $response->streamedContent();

    expect($csv)->toStartWith("\xEF\xBB\xBF")
        ->and($csv)->toContain('Competência;Instituição;Curso;Turma')
        ->and($csv)->toContain('02/2027;"Instituto Alfa"')
        ->and($csv)->toContain(';62,50;');

    $students = $this->actingAs($user)->get(route('reports.export', ['format' => 'csv', 'tab' => 'students']))->streamedContent();
    expect(substr_count($students, "\n"))->toBe(1 + 7 + 2);

    $this->actingAs($user)
        ->get(route('reports.export', ['format' => 'pdf']))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');
});

test('users without charge permission cannot see reports', function () {
    $user = userWithRole('Operacional');

    if ($user->can('charges.view')) {
        $this->markTestSkipped('Operacional tem acesso a cobranças.');
    }

    $this->actingAs($user)->get(route('reports.index'))->assertForbidden();
    $this->actingAs($user)->get(route('reports.export'))->assertForbidden();
});
