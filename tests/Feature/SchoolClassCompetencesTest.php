<?php

use App\Models\Charge;
use App\Models\Partner;
use App\Models\SchoolClass;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;

/**
 * O fechamento mensal é por INSTITUIÇÃO: a tela da turma mostra os boletos
 * da instituição (mesmo quando a turma não entrou neles) e o erro de
 * "competência já fechada" informa qual boleto já existe.
 */
beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    Mail::fake();
    fakeAsaasForBilling();
});

afterEach(function () {
    Carbon::setTestNow();
});

test('the school class page shows the institution closed competências, including those the class is not part of', function () {
    $user = userWithRole('Financeiro');
    $partner = Partner::factory()->create();
    $billedClass = SchoolClass::factory()->inProgress()->withDuration(10)->create([
        'course_id' => monthlyCourse($partner, 1000, 10)->id,
        'start_date' => '2027-01-01',
    ]);
    enroll($billedClass, '2027-01-04');
    enroll($billedClass, '2027-01-04');

    closeCompetence('2027-01');

    // Turma criada depois do fechamento: não está no boleto de 01/2027.
    $newClass = SchoolClass::factory()->inProgress()->withDuration(10)->create([
        'course_id' => monthlyCourse($partner, 1000, 10)->id,
        'start_date' => '2027-01-01',
    ]);
    $otherPartnerCharge = Charge::factory()->monthly()->create(['school_class_id' => null, 'reference_month' => '2027-01-01']);

    $charge = consolidatedCharge($partner, '2027-01');

    $this->actingAs($user)
        ->get(route('classes.show', $newClass))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('school-classes/Show')
            ->has('partnerMonthlyCharges', 1)
            ->where('partnerMonthlyCharges.0.id', $charge->id)
            ->where('partnerMonthlyCharges.0.asaas_status', 'pending')
            ->has('partnerMonthlyCharges.0.items', 0));

    $this->actingAs($user)
        ->get(route('classes.show', $billedClass))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('partnerMonthlyCharges', 1)
            ->where('partnerMonthlyCharges.0.id', $charge->id)
            ->has('partnerMonthlyCharges.0.items', 1)
            ->where('partnerMonthlyCharges.0.items.0.school_class_id', $billedClass->id)
            ->where('partnerMonthlyCharges.0.items.0.active_count', 2));

    expect($otherPartnerCharge->partner_id)->not->toBe($partner->id);
});

test('cancelled institution boletos are not listed as closed competências', function () {
    $user = userWithRole('Financeiro');
    $partner = Partner::factory()->create();
    $schoolClass = SchoolClass::factory()->inProgress()->withDuration(10)->create([
        'course_id' => monthlyCourse($partner)->id,
        'start_date' => '2027-01-01',
    ]);
    Charge::factory()->monthly()->cancelled()->create([
        'partner_id' => $partner->id,
        'school_class_id' => null,
        'reference_month' => '2027-01-01',
    ]);

    $this->actingAs($user)
        ->get(route('classes.show', $schoolClass))
        ->assertInertia(fn ($page) => $page->has('partnerMonthlyCharges', 0));
});

test('closing an already closed competência from a class that is not in the boleto tells which boleto exists', function () {
    $user = userWithRole('Financeiro');
    $partner = Partner::factory()->create();
    $billedClass = SchoolClass::factory()->inProgress()->withDuration(10)->create([
        'course_id' => monthlyCourse($partner, 1000, 10)->id,
        'start_date' => '2027-01-01',
    ]);
    enroll($billedClass, '2027-01-04');

    closeCompetence('2027-01');
    $charge = consolidatedCharge($partner, '2027-01');

    $newClass = SchoolClass::factory()->inProgress()->withDuration(10)->create([
        'course_id' => monthlyCourse($partner, 1000, 10)->id,
        'start_date' => '2027-01-01',
    ]);
    enroll($newClass, '2027-01-20');

    $this->actingAs($user)
        ->post(route('charges.generate-from-class', $newClass), ['reference_month' => '2027-01'])
        ->assertRedirect();

    $message = session('inertia.flash_data')['toast']['message'];

    expect($message)
        ->toContain('A competência 01/2027 já foi fechada para a instituição desta turma')
        ->toContain("boleto nº {$charge->id}")
        ->toContain('R$ 10,00')
        ->toContain('pendente')
        ->toContain('vale para todas as turmas mensais da instituição')
        ->toContain('Esta turma não entrou nele.');
    expect(Charge::count())->toBe(1);
});

test('closing an already closed competência from a class in the boleto shows its share and when the boleto is held', function () {
    $user = userWithRole('Financeiro');
    $partner = Partner::factory()->create();
    $schoolClass = SchoolClass::factory()->inProgress()->withDuration(10)->create([
        'course_id' => monthlyCourse($partner, 1000, 10)->id,
        'start_date' => '2027-01-01',
    ]);
    enroll($schoolClass, '2027-01-04');
    enroll($schoolClass, '2027-01-04');

    closeCompetence('2027-01');
    $charge = consolidatedCharge($partner, '2027-01');
    $charge->update(['held_at' => now(), 'hold_reasons' => ['teste']]);

    $this->actingAs($user)
        ->post(route('charges.generate-from-class', $schoolClass), ['reference_month' => '2027-01'])
        ->assertRedirect();

    $message = session('inertia.flash_data')['toast']['message'];

    expect($message)
        ->toContain("boleto nº {$charge->id}")
        ->toContain('retido, aguardando confirmação do Financeiro')
        ->toContain('Esta turma entrou nele com R$ 20,00.');
});
