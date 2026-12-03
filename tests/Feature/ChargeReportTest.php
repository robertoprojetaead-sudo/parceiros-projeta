<?php

use App\Enums\ChargeAsaasStatus;
use App\Enums\EnrollmentStatus;
use App\Mail\ChargeGeneratedMail;
use App\Mail\MonthlyCompetenciesReportMail;
use App\Models\Partner;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Services\Reports\ChargeReportBuilder;
use App\Services\Reports\ChargeReportPdf;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;

/**
 * Fase 2 — relatório em PDF por cobrança, anexado ao e-mail do boleto (que
 * é também o relatório mensal da instituição).
 */
beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    Mail::fake();
    fakeAsaasForBilling();
});

afterEach(function () {
    Carbon::setTestNow();
});

test('the report shows active students, entries, exits, per student value, installment and balance', function () {
    userWithRole('Financeiro');
    $partner = Partner::factory()->create();
    $schoolClass = SchoolClass::factory()->inProgress()->withDuration(12)->create([
        'course_id' => monthlyCourse($partner)->id,
        'start_date' => '2027-01-01',
    ]);
    $originals = collect(range(1, 10))->map(fn () => enroll($schoolClass, '2027-01-04'));
    closeCompetence('2027-01');
    consolidatedCharge($partner, '2027-01')->update(['asaas_status' => ChargeAsaasStatus::Paid]);

    changeStatus($originals[0], EnrollmentStatus::DroppedOut, '2027-02-10');
    changeStatus($originals[1], EnrollmentStatus::OnHold, '2027-02-11');
    $newcomer = enroll($schoolClass, '2027-02-03');
    closeCompetence('2027-02');

    $report = app(ChargeReportBuilder::class)->build(consolidatedCharge($partner, '2027-02'));
    $class = $report['courses'][0]['classes'][0];
    $students = collect($class['students'])->keyBy('enrollment_id');

    // R$ 2.500 × 10% = R$ 250 por aluno; 9 ativos × 250 ÷ 12 = R$ 187,50.
    expect($report['reference_month'])->toBe('02/2027')
        ->and($report['total_cents'])->toBe(18750)
        ->and($class['month_index'])->toBe(2)
        ->and($class['per_student_cents'])->toBe(25000)
        ->and($class['active_count'])->toBe(9)
        ->and($class['entries_count'])->toBe(1)
        ->and($class['exits_count'])->toBe(2)
        ->and($class['on_hold_exits_count'])->toBe(1)
        ->and($students)->toHaveCount(11)
        ->and($students[$newcomer->id]['movement'])->toBe('Entrou')
        ->and($students[$originals[0]->id]['movement'])->toBe('Saiu')
        ->and($students[$originals[0]->id]['status'])->toBe('Evadida')
        ->and($students[$originals[0]->id]['amount_cents'])->toBe(0)
        ->and($students[$originals[1]->id]['status'])->toBe('Trancada')
        // Aluno antigo: R$ 20,83 por mês, pagou janeiro.
        ->and($students[$originals[2]->id]['amount_cents'])->toBe(2083)
        ->and($students[$originals[2]->id]['billed_cents'])->toBe(4167)
        ->and($students[$originals[2]->id]['paid_cents'])->toBe(2083)
        ->and($students[$originals[2]->id]['balance_cents'])->toBe(22917)
        ->and($report['has_movements'])->toBeTrue();
});

test('the student summary lists every course of a student in more than one course', function () {
    $partner = Partner::factory()->create();
    $student = Student::factory()->create(['full_name' => 'Ana Souza']);
    $classA = SchoolClass::factory()->inProgress()->withDuration(10)->create([
        'course_id' => monthlyCourse($partner, 1000, 10)->id,
        'start_date' => '2027-01-01',
    ]);
    $classB = SchoolClass::factory()->inProgress()->withDuration(5)->create([
        'course_id' => monthlyCourse($partner, 3000, 5)->id,
        'start_date' => '2027-01-01',
    ]);
    enroll($classA, '2027-01-02')->update(['student_id' => $student->id]);
    enroll($classB, '2027-01-02')->update(['student_id' => $student->id]);
    closeCompetence('2027-01');

    $charge = consolidatedCharge($partner, '2027-01');
    $report = app(ChargeReportBuilder::class)->build($charge);

    expect($report['students'])->toHaveCount(1)
        ->and($report['students'][0]['name'])->toBe('Ana Souza')
        ->and($report['students'][0]['courses'])->toEqualCanonicalizing([$classA->course->name, $classB->course->name])
        ->and($report['students'][0]['amount_cents'])->toBe(4000);

    // Só nome, sem CPF.
    $html = view('reports.charge', ['report' => $report])->render();
    expect($html)->toContain('Ana Souza')
        ->and($html)->not->toContain($student->cpf);
});

test('the boleto e-mail carries the PDF report and marks it as sent', function () {
    userWithRole('Financeiro');
    $partner = Partner::factory()->create();
    $schoolClass = SchoolClass::factory()->inProgress()->withDuration(10)->create([
        'course_id' => monthlyCourse($partner, 1000, 10)->id,
        'start_date' => '2027-01-01',
    ]);
    enroll($schoolClass, '2027-01-02');
    closeCompetence('2027-01');

    $charge = consolidatedCharge($partner, '2027-01');
    expect($charge->report_sent_at)->not->toBeNull();

    Mail::assertSent(ChargeGeneratedMail::class, function (ChargeGeneratedMail $mail) use ($charge) {
        $attachment = $mail->attachments()[0];

        return $attachment->as === "relatorio-cobranca-{$charge->id}-2027-01.pdf"
            && $attachment->mime === 'application/pdf'
            && $mail->charge->is($charge)
            && str_contains($mail->envelope()->subject, 'Boleto e relatório');
    });

    expect(app(ChargeReportPdf::class)->render($charge))->toStartWith('%PDF');
});

test('a held boleto sends nothing to the institution until it is confirmed', function () {
    userWithRole('Financeiro');
    $partner = Partner::factory()->create();
    $schoolClass = SchoolClass::factory()->inProgress()->withDuration(10)->create([
        'course_id' => monthlyCourse($partner, 1000, 10)->id,
        'start_date' => '2027-01-01',
    ]);
    collect(range(1, 5))->each(fn () => enroll($schoolClass, '2027-01-02'));
    closeCompetence('2027-01');
    collect(range(1, 3))->each(fn () => enroll($schoolClass, '2027-02-02'));
    Mail::fake();
    closeCompetence('2027-02');

    $held = consolidatedCharge($partner, '2027-02');
    Mail::assertNotSent(ChargeGeneratedMail::class);
    expect($held->report_sent_at)->toBeNull();

    $this->actingAs(userWithRole('Financeiro'))->post(route('charges.release', $held));

    Mail::assertSent(ChargeGeneratedMail::class, 1);
    expect($held->fresh()->report_sent_at)->not->toBeNull();
});

test('an institution with nothing to bill gets no e-mail', function () {
    userWithRole('Financeiro');
    $partner = Partner::factory()->create();
    $schoolClass = SchoolClass::factory()->inProgress()->withDuration(10)->create([
        'course_id' => monthlyCourse($partner, 1000, 10)->id,
        'start_date' => '2027-01-01',
    ]);
    enroll($schoolClass, '2027-01-02', EnrollmentStatus::OnHold);

    closeCompetence('2027-01');

    expect(consolidatedCharge($partner, '2027-01'))->toBeNull();
    Mail::assertNotSent(ChargeGeneratedMail::class);
});

test('a failed institution e-mail is reported to Financeiro', function () {
    userWithRole('Financeiro');
    $partner = Partner::factory()->create();
    $schoolClass = SchoolClass::factory()->inProgress()->withDuration(10)->create([
        'course_id' => monthlyCourse($partner, 1000, 10)->id,
        'start_date' => '2027-01-01',
    ]);
    enroll($schoolClass, '2027-01-02');

    Mail::shouldReceive('to')->andReturnUsing(function ($recipients) {
        $pending = Mockery::mock();
        $pending->shouldReceive('send')->andReturnUsing(function ($mailable) {
            if ($mailable instanceof ChargeGeneratedMail) {
                throw new RuntimeException('SMTP fora do ar');
            }

            $GLOBALS['financeReport'] = $mailable;
        });

        return $pending;
    });

    closeCompetence('2027-01');

    expect(consolidatedCharge($partner, '2027-01')->report_sent_at)->toBeNull()
        ->and($GLOBALS['financeReport'])->toBeInstanceOf(MonthlyCompetenciesReportMail::class)
        ->and(collect($GLOBALS['financeReport']->failed)->pluck('reason')->implode(' '))->toContain('não chegou à instituição');
});

test('the PDF report can be downloaded from the charge screen', function () {
    userWithRole('Financeiro');
    $partner = Partner::factory()->create();
    $schoolClass = SchoolClass::factory()->inProgress()->withDuration(10)->create([
        'course_id' => monthlyCourse($partner, 1000, 10)->id,
        'start_date' => '2027-01-01',
    ]);
    enroll($schoolClass, '2027-01-02');
    closeCompetence('2027-01');
    $charge = consolidatedCharge($partner, '2027-01');

    $this->actingAs(userWithRole('Consulta'))
        ->get(route('charges.report', $charge))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');

    $this->get(route('charges.report', $charge));
    auth()->logout();
    $this->get(route('charges.report', $charge))->assertRedirect(route('login'));
});
