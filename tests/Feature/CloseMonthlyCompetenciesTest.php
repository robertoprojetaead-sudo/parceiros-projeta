<?php

use App\Enums\SchoolClassStatus;
use App\Mail\ChargeGeneratedMail;
use App\Mail\MonthlyCompetenciesReportMail;
use App\Models\BillingModality;
use App\Models\Charge;
use App\Models\ChargeItem;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Partner;
use App\Models\SchoolClass;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    Carbon::setTestNow('2026-08-03 02:00:00');
});

afterEach(function () {
    Carbon::setTestNow();
});

function fakeAsaasForClosing(): void
{
    Http::fake(function (ClientRequest $request) {
        if (str_contains($request->url(), '/notifications')) {
            if ($request->method() === 'GET') {
                return Http::response(['data' => [['id' => 'not_123', 'enabled' => true]]]);
            }

            return Http::response(['id' => 'not_123', 'enabled' => false]);
        }

        if (str_contains($request->url(), '/customers')) {
            return Http::response(['id' => 'cus_123']);
        }

        return Http::response([
            'id' => 'pay_123',
            'status' => 'PENDING',
            'invoiceUrl' => 'https://sandbox.asaas.com/i/pay_123',
        ]);
    });
}

test('the command closes the previous month for every in-progress school class with monthly billing', function () {
    fakeAsaasForClosing();
    Mail::fake();
    $financeiro = userWithRole('Financeiro');

    $billingModality = BillingModality::factory()->monthly()->create();
    $partner = Partner::factory()->create();
    $course = Course::factory()->create([
        'partner_id' => $partner->id,
        'billing_modality_id' => $billingModality->id,
        'total_value' => 1000,
        'certification_percentage' => 10,
    ]);
    $schoolClass = SchoolClass::factory()->inProgress()->withDuration(10)->create(['course_id' => $course->id, 'start_date' => '2026-05-01']);
    Enrollment::factory()->create(['school_class_id' => $schoolClass->id, 'enrollment_date' => '2026-05-01']);
    Enrollment::factory()->create(['school_class_id' => $schoolClass->id, 'enrollment_date' => '2026-05-01']);

    $this->artisan('charges:close-monthly-competencies')->assertSuccessful();

    // valor por aluno = 1000 × 10% = 100; parcela = 100 ÷ 10 (meses) × 2 (alunos) = 20.
    $this->assertDatabaseHas('charges', [
        'school_class_id' => null,
        'partner_id' => $partner->id,
        'type' => 'monthly',
        'base_value' => 200.00,
        'charged_value' => 20.00,
    ]);

    Mail::assertSent(MonthlyCompetenciesReportMail::class, function (MonthlyCompetenciesReportMail $mail) use ($financeiro) {
        return $mail->hasTo($financeiro->email)
            && count($mail->closed) === 1
            && $mail->closed[0]['value'] === '20.00';
    });

    Mail::assertSent(ChargeGeneratedMail::class, fn (ChargeGeneratedMail $mail) => $mail->charge->partner_id === $partner->id);
});

test('a school class without any billable enrollment is skipped and reported, not failed', function () {
    fakeAsaasForClosing();
    Mail::fake();
    userWithRole('Financeiro');

    $billingModality = BillingModality::factory()->monthly()->create();
    $course = Course::factory()->create(['billing_modality_id' => $billingModality->id]);
    $schoolClass = SchoolClass::factory()->inProgress()->withDuration(12)->create(['course_id' => $course->id, 'start_date' => '2026-05-01']);
    Enrollment::factory()->droppedOut()->create(['school_class_id' => $schoolClass->id, 'enrollment_date' => '2026-05-01']);

    $this->artisan('charges:close-monthly-competencies')->assertSuccessful();

    expect(Charge::count())->toBe(0);

    Mail::assertSent(MonthlyCompetenciesReportMail::class, fn (MonthlyCompetenciesReportMail $mail) => count($mail->skipped) === 1 && count($mail->failed) === 0);
});

test('a school class without duration_months configured is reported as failed', function () {
    fakeAsaasForClosing();
    Mail::fake();
    userWithRole('Financeiro');

    $billingModality = BillingModality::factory()->monthly()->create();
    $course = Course::factory()->create(['billing_modality_id' => $billingModality->id]);
    $schoolClass = SchoolClass::factory()->inProgress()->create(['course_id' => $course->id]);
    Enrollment::factory()->create(['school_class_id' => $schoolClass->id]);

    $this->artisan('charges:close-monthly-competencies')->assertSuccessful();

    expect(Charge::count())->toBe(0);

    Mail::assertSent(MonthlyCompetenciesReportMail::class, fn (MonthlyCompetenciesReportMail $mail) => count($mail->failed) === 1 && count($mail->skipped) === 0);
});

test('a school class already closed manually before the cron runs is not reported', function () {
    fakeAsaasForClosing();
    Mail::fake();
    userWithRole('Financeiro');

    $billingModality = BillingModality::factory()->monthly()->create();
    $course = Course::factory()->create(['billing_modality_id' => $billingModality->id]);
    $schoolClass = SchoolClass::factory()->inProgress()->create(['course_id' => $course->id]);
    Charge::factory()->create([
        'school_class_id' => $schoolClass->id,
        'type' => 'monthly',
        'reference_month' => '2026-07-01',
    ]);

    $this->artisan('charges:close-monthly-competencies')->assertSuccessful();

    expect(Charge::where('school_class_id', $schoolClass->id)->count())->toBe(1);
    Mail::assertNotSent(MonthlyCompetenciesReportMail::class);
});

test('a failure on one school class does not block the others and is reported', function () {
    Mail::fake();
    userWithRole('Financeiro');

    $billingModality = BillingModality::factory()->monthly()->create();

    $failingCourse = Course::factory()->create(['billing_modality_id' => $billingModality->id]);
    $failingClass = SchoolClass::factory()->inProgress()->withDuration(12)->create(['course_id' => $failingCourse->id, 'start_date' => '2026-05-01']);
    Enrollment::factory()->create(['school_class_id' => $failingClass->id, 'enrollment_date' => '2026-05-01']);

    $okCourse = Course::factory()->create(['billing_modality_id' => $billingModality->id]);
    $okClass = SchoolClass::factory()->inProgress()->withDuration(12)->create(['course_id' => $okCourse->id, 'start_date' => '2026-05-01']);
    Enrollment::factory()->create(['school_class_id' => $okClass->id, 'enrollment_date' => '2026-05-01']);

    Http::fake(function (ClientRequest $request) use ($failingCourse) {
        if (str_contains($request->url(), '/customers') && $request->method() === 'POST') {
            $isFailingPartner = str_contains((string) $request->data()['cpfCnpj'], preg_replace('/\D/', '', $failingCourse->partner->cnpj));

            return $isFailingPartner
                ? Http::response(['errors' => [['description' => 'Serviço indisponível.']]], 500)
                : Http::response(['id' => 'cus_ok']);
        }

        if (str_contains($request->url(), '/notifications')) {
            if ($request->method() === 'GET') {
                return Http::response(['data' => [['id' => 'not_123', 'enabled' => true]]]);
            }

            return Http::response(['id' => 'not_123', 'enabled' => false]);
        }

        return Http::response([
            'id' => 'pay_123',
            'status' => 'PENDING',
            'invoiceUrl' => 'https://sandbox.asaas.com/i/pay_123',
        ]);
    });

    $this->artisan('charges:close-monthly-competencies')->assertSuccessful();

    expect(ChargeItem::where('school_class_id', $okClass->id)->count())->toBe(1);
    expect(ChargeItem::where('school_class_id', $failingClass->id)->count())->toBe(0);
    expect(Charge::where('partner_id', $failingCourse->partner_id)->count())->toBe(0);

    Mail::assertSent(MonthlyCompetenciesReportMail::class, function (MonthlyCompetenciesReportMail $mail) {
        return count($mail->closed) === 1 && count($mail->failed) === 1;
    });
});

test('a planned or completed school class is not touched by the automatic closing', function () {
    fakeAsaasForClosing();
    Mail::fake();

    $billingModality = BillingModality::factory()->monthly()->create();
    $course = Course::factory()->create(['billing_modality_id' => $billingModality->id]);
    $plannedClass = SchoolClass::factory()->create(['course_id' => $course->id, 'status' => SchoolClassStatus::Planned]);
    $completedClass = SchoolClass::factory()->completed()->create(['course_id' => $course->id]);

    Enrollment::factory()->create(['school_class_id' => $plannedClass->id]);
    Enrollment::factory()->create(['school_class_id' => $completedClass->id]);

    $this->artisan('charges:close-monthly-competencies')->assertSuccessful();

    expect(Charge::count())->toBe(0);
    Mail::assertNotSent(MonthlyCompetenciesReportMail::class);
});

test('only active users with the Financeiro role receive the report', function () {
    fakeAsaasForClosing();
    Mail::fake();

    $financeiro = userWithRole('Financeiro');
    $inactiveFinanceiro = userWithRole('Financeiro');
    $inactiveFinanceiro->update(['is_active' => false]);
    $administrador = userWithRole('Administrador');

    $billingModality = BillingModality::factory()->monthly()->create();
    $course = Course::factory()->create(['billing_modality_id' => $billingModality->id]);
    $schoolClass = SchoolClass::factory()->inProgress()->withDuration(12)->create(['course_id' => $course->id, 'start_date' => '2026-05-01']);
    Enrollment::factory()->create(['school_class_id' => $schoolClass->id, 'enrollment_date' => '2026-05-01']);

    $this->artisan('charges:close-monthly-competencies')->assertSuccessful();

    Mail::assertSent(MonthlyCompetenciesReportMail::class, function (MonthlyCompetenciesReportMail $mail) use ($financeiro, $inactiveFinanceiro, $administrador) {
        return $mail->hasTo($financeiro->email)
            && ! $mail->hasTo($inactiveFinanceiro->email)
            && ! $mail->hasTo($administrador->email);
    });
});
