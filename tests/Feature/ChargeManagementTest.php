<?php

use App\Enums\ChargeAsaasStatus;
use App\Enums\EnrollmentStatus;
use App\Mail\ChargeGeneratedMail;
use App\Models\BillingModality;
use App\Models\Charge;
use App\Models\ChargeItem;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Partner;
use App\Models\SchoolClass;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

/**
 * Fake genérico do Asaas: cliente novo sempre 'cus_123', pagamento novo/editado
 * sempre 'pay_123' pendente, uma notificação ativa que o fluxo desativa a cada
 * cobrança gerada — cobre create/update/cancel. Testes que precisam de um
 * status específico (ex.: refreshStatus) sobrescrevem com seu próprio fake.
 */
function fakeAsaas(): void
{
    Http::fake(function (ClientRequest $request) {
        if (str_contains($request->url(), '/notifications')) {
            if ($request->method() === 'GET') {
                return Http::response([
                    'data' => [
                        ['id' => 'not_123', 'enabled' => true],
                    ],
                ]);
            }

            return Http::response(['id' => 'not_123', 'enabled' => false]);
        }

        if (str_contains($request->url(), '/customers')) {
            return Http::response(['id' => 'cus_123']);
        }

        if ($request->method() === 'DELETE') {
            return Http::response(['deleted' => true]);
        }

        return Http::response([
            'id' => 'pay_123',
            'status' => 'PENDING',
            'invoiceUrl' => 'https://sandbox.asaas.com/i/pay_123',
        ]);
    });
}

test('guests are redirected to the login page', function () {
    $charge = Charge::factory()->create();

    $this->get(route('charges.index'))->assertRedirect(route('login'));
    $this->get(route('charges.edit', $charge))->assertRedirect(route('login'));
});

test('financeiro can list and filter charges', function () {
    $user = userWithRole('Financeiro');
    $partner = Partner::factory()->create();
    Charge::factory()->create(['partner_id' => $partner->id]);
    Charge::factory()->paid()->create();

    $this->actingAs($user)
        ->get(route('charges.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('charges/Index')
            ->has('charges.data', 2));

    $this->actingAs($user)
        ->get(route('charges.index', ['partner_id' => $partner->id]))
        ->assertInertia(fn ($page) => $page->has('charges.data', 1));

    $this->actingAs($user)
        ->get(route('charges.index', ['asaas_status' => 'paid']))
        ->assertInertia(fn ($page) => $page->has('charges.data', 1));
});

test('financeiro can generate a single charge from an enrollment', function () {
    fakeAsaas();

    $user = userWithRole('Financeiro');
    $billingModality = BillingModality::factory()->single()->create();
    $partner = Partner::factory()->create();
    $course = Course::factory()->create([
        'partner_id' => $partner->id,
        'billing_modality_id' => $billingModality->id,
        'total_value' => 1000,
        'certification_percentage' => 10,
    ]);
    $schoolClass = SchoolClass::factory()->create(['course_id' => $course->id]);
    $enrollment = Enrollment::factory()->graduating()->create(['school_class_id' => $schoolClass->id]);

    $this->actingAs($user)
        ->post(route('charges.generate-from-enrollment', $enrollment))
        ->assertRedirect();

    $this->assertDatabaseHas('charges', [
        'enrollment_id' => $enrollment->id,
        'partner_id' => $partner->id,
        'course_id' => $course->id,
        'school_class_id' => $schoolClass->id,
        'type' => 'single',
        'charged_value' => 100.00,
        'asaas_charge_id' => 'pay_123',
        'boleto_url' => 'https://sandbox.asaas.com/i/pay_123',
        'asaas_status' => ChargeAsaasStatus::Pending->value,
    ]);

    expect($partner->fresh()->asaas_customer_id)->toBe('cus_123');
    // customer create + notifications list + notification disable + payment create
    Http::assertSentCount(4);

    // Fase 2: descrição só com números, sem o nome do curso.
    $expected = "Curso {$course->id} | Turma {$schoolClass->id} | Alunos 1 | Valor/aluno 100,00 | Total 100,00";
    Http::assertSent(fn ($request) => str_contains($request->url(), '/payments') && $request['description'] === $expected);
    expect(Charge::query()->where('enrollment_id', $enrollment->id)->value('asaas_description'))->toBe($expected);
});

test('generating a single charge notifies the partner by e-mail', function () {
    fakeAsaas();
    Mail::fake();

    $user = userWithRole('Financeiro');
    $billingModality = BillingModality::factory()->single()->create();
    $partner = Partner::factory()->create(['notify_email' => 'financeiro@parceiro.example']);
    $course = Course::factory()->create(['partner_id' => $partner->id, 'billing_modality_id' => $billingModality->id]);
    $schoolClass = SchoolClass::factory()->create(['course_id' => $course->id]);
    $enrollment = Enrollment::factory()->graduating()->create(['school_class_id' => $schoolClass->id]);

    $this->actingAs($user)
        ->post(route('charges.generate-from-enrollment', $enrollment))
        ->assertRedirect();

    Mail::assertSent(ChargeGeneratedMail::class, fn (ChargeGeneratedMail $mail) => $mail->hasTo('financeiro@parceiro.example'));
});

test('generating a charge disables the customer notifications on Asaas', function () {
    fakeAsaas();

    $user = userWithRole('Financeiro');
    $billingModality = BillingModality::factory()->single()->create();
    $partner = Partner::factory()->create(['asaas_customer_id' => 'cus_existing']);
    $course = Course::factory()->create([
        'partner_id' => $partner->id,
        'billing_modality_id' => $billingModality->id,
    ]);
    $schoolClass = SchoolClass::factory()->create(['course_id' => $course->id]);
    $enrollment = Enrollment::factory()->graduating()->create(['school_class_id' => $schoolClass->id]);

    $this->actingAs($user)
        ->post(route('charges.generate-from-enrollment', $enrollment))
        ->assertRedirect();

    Http::assertSent(fn (ClientRequest $request) => $request->method() === 'GET'
        && str_contains($request->url(), '/customers/cus_existing/notifications'));

    Http::assertSent(fn (ClientRequest $request) => $request->method() === 'PUT'
        && str_contains($request->url(), '/notifications/not_123')
        && $request['enabled'] === false);
});

test('generating a charge is blocked when Asaas notifications cannot be disabled', function () {
    Http::fake(function (ClientRequest $request) {
        if (str_contains($request->url(), '/notifications')) {
            return Http::response(['errors' => [['description' => 'Serviço indisponível.']]], 500);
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

    $user = userWithRole('Financeiro');
    $billingModality = BillingModality::factory()->single()->create();
    $course = Course::factory()->create(['billing_modality_id' => $billingModality->id]);
    $schoolClass = SchoolClass::factory()->create(['course_id' => $course->id]);
    $enrollment = Enrollment::factory()->graduating()->create(['school_class_id' => $schoolClass->id]);

    $this->actingAs($user)
        ->post(route('charges.generate-from-enrollment', $enrollment))
        ->assertRedirect();

    expect(Charge::count())->toBe(0);
    Http::assertNotSent(fn (ClientRequest $request) => str_contains($request->url(), '/payments'));
});

test('a failure creating the asaas customer is logged with full context', function () {
    Http::fake(function (ClientRequest $request) {
        if (str_contains($request->url(), '/customers')) {
            return Http::response(['errors' => [['description' => 'CPF/CNPJ inválido.']]], 400);
        }

        return Http::response([]);
    });

    Log::shouldReceive('error')
        ->once()
        ->withArgs(function (string $message, array $context) {
            return $message === 'Asaas: resposta de erro'
                && $context['endpoint'] === 'customers'
                && $context['http_method'] === 'POST'
                && $context['status'] === 400
                && array_key_exists('partner_id', $context)
                && array_key_exists('response', $context);
        });

    $user = userWithRole('Financeiro');
    $billingModality = BillingModality::factory()->single()->create();
    $course = Course::factory()->create(['billing_modality_id' => $billingModality->id]);
    $schoolClass = SchoolClass::factory()->create(['course_id' => $course->id]);
    $enrollment = Enrollment::factory()->graduating()->create(['school_class_id' => $schoolClass->id]);

    $this->actingAs($user)
        ->post(route('charges.generate-from-enrollment', $enrollment))
        ->assertRedirect();

    expect(Charge::count())->toBe(0);
});

test('a connection failure talking to Asaas is logged and surfaced as a friendly error, not a crash', function () {
    Http::fake(function () {
        throw new ConnectionException('cURL error 28: Operation timed out');
    });

    Log::shouldReceive('error')
        ->once()
        ->withArgs(function (string $message, array $context) {
            return $message === 'Asaas: falha de conexão'
                && $context['endpoint'] === 'customers'
                && array_key_exists('exception', $context);
        });

    $user = userWithRole('Financeiro');
    $billingModality = BillingModality::factory()->single()->create();
    $course = Course::factory()->create(['billing_modality_id' => $billingModality->id]);
    $schoolClass = SchoolClass::factory()->create(['course_id' => $course->id]);
    $enrollment = Enrollment::factory()->graduating()->create(['school_class_id' => $schoolClass->id]);

    $this->actingAs($user)
        ->post(route('charges.generate-from-enrollment', $enrollment))
        ->assertRedirect();

    expect(Charge::count())->toBe(0);
});

test('generating a charge sends the fixed split when PARTNER_WALLET_ID/PARTNER_SPLIT_PERCENTAGE are configured', function () {
    config([
        'services.asaas.split_wallet_id' => 'wallet-abc-123',
        'services.asaas.split_percentage' => 15.5,
        'services.asaas.boleto_fee' => 1.99,
    ]);
    fakeAsaas();

    $user = userWithRole('Financeiro');
    $billingModality = BillingModality::factory()->single()->create();
    $course = Course::factory()->create([
        'billing_modality_id' => $billingModality->id,
        'total_value' => 1000,
        'certification_percentage' => 10,
    ]);
    $schoolClass = SchoolClass::factory()->create(['course_id' => $course->id]);
    $enrollment = Enrollment::factory()->graduating()->create(['school_class_id' => $schoolClass->id]);

    $this->actingAs($user)
        ->post(route('charges.generate-from-enrollment', $enrollment))
        ->assertRedirect();

    Http::assertSent(function (ClientRequest $request) {
        return str_contains($request->url(), '/payments')
            && $request['split'] === [[
                'walletId' => 'wallet-abc-123',
                'fixedValue' => 15.5,
            ]];
    });
});

test('the split is capped to the net value when the boleto fee is larger than the institution margin', function () {
    config([
        'services.asaas.split_wallet_id' => 'wallet-abc-123',
        'services.asaas.split_percentage' => 90,
        'services.asaas.boleto_fee' => 1.99,
    ]);
    fakeAsaas();

    $user = userWithRole('Financeiro');
    $billingModality = BillingModality::factory()->single()->create();
    $course = Course::factory()->create([
        'billing_modality_id' => $billingModality->id,
        'total_value' => 10,
        'certification_percentage' => 100,
    ]);
    $schoolClass = SchoolClass::factory()->create(['course_id' => $course->id]);
    $enrollment = Enrollment::factory()->graduating()->create(['school_class_id' => $schoolClass->id]);

    $this->actingAs($user)
        ->post(route('charges.generate-from-enrollment', $enrollment))
        ->assertRedirect();

    Http::assertSent(function (ClientRequest $request) {
        return str_contains($request->url(), '/payments')
            && $request['split'] === [[
                'walletId' => 'wallet-abc-123',
                'fixedValue' => 8.01,
            ]];
    });
});

test('generating a charge omits the split when PARTNER_WALLET_ID is not configured', function () {
    config([
        'services.asaas.split_wallet_id' => null,
        'services.asaas.split_percentage' => null,
    ]);
    fakeAsaas();

    $user = userWithRole('Financeiro');
    $billingModality = BillingModality::factory()->single()->create();
    $course = Course::factory()->create([
        'billing_modality_id' => $billingModality->id,
        'total_value' => 1000,
        'certification_percentage' => 10,
    ]);
    $schoolClass = SchoolClass::factory()->create(['course_id' => $course->id]);
    $enrollment = Enrollment::factory()->graduating()->create(['school_class_id' => $schoolClass->id]);

    $this->actingAs($user)
        ->post(route('charges.generate-from-enrollment', $enrollment))
        ->assertRedirect();

    Http::assertSent(function (ClientRequest $request) {
        return str_contains($request->url(), '/payments')
            && ! array_key_exists('split', $request->data());
    });
});

test('an existing asaas customer id is reused instead of creating a new one', function () {
    fakeAsaas();

    $user = userWithRole('Financeiro');
    $billingModality = BillingModality::factory()->single()->create();
    $partner = Partner::factory()->create(['asaas_customer_id' => 'cus_existing']);
    $course = Course::factory()->create([
        'partner_id' => $partner->id,
        'billing_modality_id' => $billingModality->id,
    ]);
    $schoolClass = SchoolClass::factory()->create(['course_id' => $course->id]);
    $enrollment = Enrollment::factory()->graduating()->create(['school_class_id' => $schoolClass->id]);

    $this->actingAs($user)->post(route('charges.generate-from-enrollment', $enrollment));

    Http::assertNotSent(fn (ClientRequest $request) => $request->method() === 'POST'
        && str_ends_with($request->url(), '/customers'));
    // notifications list + notification disable + payment create
    Http::assertSentCount(3);
});

test('generating a charge for an enrollment that already has an open one is blocked', function () {
    fakeAsaas();

    $user = userWithRole('Financeiro');
    $billingModality = BillingModality::factory()->single()->create();
    $course = Course::factory()->create(['billing_modality_id' => $billingModality->id]);
    $schoolClass = SchoolClass::factory()->create(['course_id' => $course->id]);
    $enrollment = Enrollment::factory()->graduating()->create(['school_class_id' => $schoolClass->id]);
    Charge::factory()->create(['enrollment_id' => $enrollment->id, 'type' => 'single']);

    $this->actingAs($user)
        ->post(route('charges.generate-from-enrollment', $enrollment))
        ->assertRedirect();

    expect(Charge::where('enrollment_id', $enrollment->id)->count())->toBe(1);
    Http::assertNothingSent();
});

test('generating a charge for an enrollment whose previous charge was cancelled is allowed', function () {
    fakeAsaas();

    $user = userWithRole('Financeiro');
    $billingModality = BillingModality::factory()->single()->create();
    $course = Course::factory()->create(['billing_modality_id' => $billingModality->id]);
    $schoolClass = SchoolClass::factory()->create(['course_id' => $course->id]);
    $enrollment = Enrollment::factory()->graduating()->create(['school_class_id' => $schoolClass->id]);
    Charge::factory()->create([
        'enrollment_id' => $enrollment->id,
        'type' => 'single',
        'asaas_status' => ChargeAsaasStatus::Cancelled,
    ]);

    $this->actingAs($user)
        ->post(route('charges.generate-from-enrollment', $enrollment))
        ->assertRedirect();

    expect(Charge::where('enrollment_id', $enrollment->id)->count())->toBe(2);
});

test('generating a single charge for an enrollment that is not graduating is blocked', function () {
    fakeAsaas();

    $user = userWithRole('Financeiro');
    $billingModality = BillingModality::factory()->single()->create();
    $course = Course::factory()->create(['billing_modality_id' => $billingModality->id]);
    $schoolClass = SchoolClass::factory()->create(['course_id' => $course->id]);
    $enrollment = Enrollment::factory()->create(['school_class_id' => $schoolClass->id]);

    $this->actingAs($user)
        ->post(route('charges.generate-from-enrollment', $enrollment))
        ->assertRedirect();

    expect(Charge::count())->toBe(0);
    Http::assertNothingSent();
});

test('generating a single charge for a monthly-modality course is blocked', function () {
    fakeAsaas();

    $user = userWithRole('Financeiro');
    $billingModality = BillingModality::factory()->monthly()->create();
    $course = Course::factory()->create(['billing_modality_id' => $billingModality->id]);
    $schoolClass = SchoolClass::factory()->create(['course_id' => $course->id]);
    $enrollment = Enrollment::factory()->create(['school_class_id' => $schoolClass->id]);

    $this->actingAs($user)
        ->post(route('charges.generate-from-enrollment', $enrollment))
        ->assertRedirect();

    expect(Charge::count())->toBe(0);
    Http::assertNothingSent();
});

test('financeiro can generate a consolidated charge for multiple graduating enrollments', function () {
    fakeAsaas();

    $user = userWithRole('Financeiro');
    $billingModality = BillingModality::factory()->single()->create();
    $partner = Partner::factory()->create();
    $course = Course::factory()->create([
        'partner_id' => $partner->id,
        'billing_modality_id' => $billingModality->id,
        'total_value' => 1000,
        'certification_percentage' => 10,
    ]);
    $schoolClass = SchoolClass::factory()->create(['course_id' => $course->id]);
    $enrollmentA = Enrollment::factory()->graduating()->create(['school_class_id' => $schoolClass->id]);
    $enrollmentB = Enrollment::factory()->graduating()->create(['school_class_id' => $schoolClass->id]);

    $this->actingAs($user)
        ->post(route('charges.generate-bulk', $schoolClass), [
            'enrollment_ids' => [$enrollmentA->id, $enrollmentB->id],
        ])
        ->assertRedirect();

    expect(Charge::count())->toBe(1);

    $charge = Charge::first();
    expect($charge->enrollment_id)->toBeNull();
    expect((float) $charge->base_value)->toBe(2000.0);
    expect((float) $charge->charged_value)->toBe(200.0);
    expect($charge->enrollments()->pluck('enrollments.id')->sort()->values()->all())
        ->toBe([$enrollmentA->id, $enrollmentB->id]);

    // customer create + notifications list + notification disable + payment create
    Http::assertSentCount(4);
});

test('generating a bulk charge notifies the partner by e-mail', function () {
    fakeAsaas();
    Mail::fake();

    $user = userWithRole('Financeiro');
    $billingModality = BillingModality::factory()->single()->create();
    $partner = Partner::factory()->create(['notify_email' => 'financeiro@parceiro.example']);
    $course = Course::factory()->create(['partner_id' => $partner->id, 'billing_modality_id' => $billingModality->id]);
    $schoolClass = SchoolClass::factory()->create(['course_id' => $course->id]);
    $enrollmentA = Enrollment::factory()->graduating()->create(['school_class_id' => $schoolClass->id]);
    $enrollmentB = Enrollment::factory()->graduating()->create(['school_class_id' => $schoolClass->id]);

    $this->actingAs($user)
        ->post(route('charges.generate-bulk', $schoolClass), [
            'enrollment_ids' => [$enrollmentA->id, $enrollmentB->id],
        ])
        ->assertRedirect();

    Mail::assertSent(ChargeGeneratedMail::class, fn (ChargeGeneratedMail $mail) => $mail->hasTo('financeiro@parceiro.example'));
});

test('bulk charge generation is blocked when a selected enrollment is not graduating', function () {
    fakeAsaas();

    $user = userWithRole('Financeiro');
    $billingModality = BillingModality::factory()->single()->create();
    $course = Course::factory()->create(['billing_modality_id' => $billingModality->id]);
    $schoolClass = SchoolClass::factory()->create(['course_id' => $course->id]);
    $graduating = Enrollment::factory()->graduating()->create(['school_class_id' => $schoolClass->id]);
    $active = Enrollment::factory()->create(['school_class_id' => $schoolClass->id]);

    $this->actingAs($user)
        ->post(route('charges.generate-bulk', $schoolClass), [
            'enrollment_ids' => [$graduating->id, $active->id],
        ])
        ->assertRedirect();

    expect(Charge::count())->toBe(0);
    Http::assertNothingSent();
});

test('bulk charge generation is blocked when a selected enrollment already has an open charge', function () {
    fakeAsaas();

    $user = userWithRole('Financeiro');
    $billingModality = BillingModality::factory()->single()->create();
    $course = Course::factory()->create(['billing_modality_id' => $billingModality->id]);
    $schoolClass = SchoolClass::factory()->create(['course_id' => $course->id]);
    $enrollmentA = Enrollment::factory()->graduating()->create(['school_class_id' => $schoolClass->id]);
    $enrollmentB = Enrollment::factory()->graduating()->create(['school_class_id' => $schoolClass->id]);
    Charge::factory()->create(['enrollment_id' => $enrollmentA->id, 'type' => 'single']);

    $this->actingAs($user)
        ->post(route('charges.generate-bulk', $schoolClass), [
            'enrollment_ids' => [$enrollmentA->id, $enrollmentB->id],
        ])
        ->assertRedirect();

    expect(Charge::count())->toBe(1);
    Http::assertNothingSent();
});

test('bulk charge generation is blocked when a selected enrollment belongs to another school class', function () {
    fakeAsaas();

    $user = userWithRole('Financeiro');
    $billingModality = BillingModality::factory()->single()->create();
    $course = Course::factory()->create(['billing_modality_id' => $billingModality->id]);
    $schoolClass = SchoolClass::factory()->create(['course_id' => $course->id]);
    $otherClass = SchoolClass::factory()->create(['course_id' => $course->id]);
    $enrollmentA = Enrollment::factory()->graduating()->create(['school_class_id' => $schoolClass->id]);
    $enrollmentOutside = Enrollment::factory()->graduating()->create(['school_class_id' => $otherClass->id]);

    $this->actingAs($user)
        ->post(route('charges.generate-bulk', $schoolClass), [
            'enrollment_ids' => [$enrollmentA->id, $enrollmentOutside->id],
        ])
        ->assertRedirect();

    expect(Charge::count())->toBe(0);
    Http::assertNothingSent();
});

test('bulk charge generation is blocked for a monthly-modality course', function () {
    $user = userWithRole('Financeiro');
    $billingModality = BillingModality::factory()->monthly()->create();
    $course = Course::factory()->create(['billing_modality_id' => $billingModality->id]);
    $schoolClass = SchoolClass::factory()->create(['course_id' => $course->id]);
    $enrollment = Enrollment::factory()->graduating()->create(['school_class_id' => $schoolClass->id]);

    $this->actingAs($user)
        ->post(route('charges.generate-bulk', $schoolClass), ['enrollment_ids' => [$enrollment->id]])
        ->assertRedirect();

    expect(Charge::count())->toBe(0);
});

test('operacional and consulta cannot generate bulk charges', function () {
    $billingModality = BillingModality::factory()->single()->create();
    $course = Course::factory()->create(['billing_modality_id' => $billingModality->id]);
    $schoolClass = SchoolClass::factory()->create(['course_id' => $course->id]);
    $enrollment = Enrollment::factory()->graduating()->create(['school_class_id' => $schoolClass->id]);

    foreach (['Operacional', 'Consulta'] as $role) {
        $user = userWithRole($role);

        $this->actingAs($user)
            ->post(route('charges.generate-bulk', $schoolClass), ['enrollment_ids' => [$enrollment->id]])
            ->assertForbidden();
    }
});

test('financeiro can close a competência from a school class and generate the institution monthly boleto', function () {
    fakeAsaas();
    Mail::fake();

    $user = userWithRole('Financeiro');
    $billingModality = BillingModality::factory()->monthly()->create();
    $partner = Partner::factory()->create();
    $course = Course::factory()->create([
        'partner_id' => $partner->id,
        'billing_modality_id' => $billingModality->id,
        'total_value' => 1000,
        'certification_percentage' => 10,
    ]);
    $schoolClass = SchoolClass::factory()->withDuration(10)->create(['course_id' => $course->id, 'start_date' => '2026-07-01']);
    // Uma Evadida e uma Trancada — não contam para a quantidade de alunos.
    Enrollment::factory()->create(['school_class_id' => $schoolClass->id, 'enrollment_date' => '2026-07-01']);
    Enrollment::factory()->create(['school_class_id' => $schoolClass->id, 'enrollment_date' => '2026-07-01']);
    Enrollment::factory()->droppedOut()->create(['school_class_id' => $schoolClass->id, 'enrollment_date' => '2026-07-01']);
    Enrollment::factory()->create(['school_class_id' => $schoolClass->id, 'enrollment_date' => '2026-07-01', 'status' => EnrollmentStatus::OnHold]);

    $this->actingAs($user)
        ->post(route('charges.generate-from-class', $schoolClass), ['reference_month' => '2026-07'])
        ->assertRedirect();

    // valor por aluno = 1000 × 10% = 100; parcela = 100 ÷ 10 (meses) × 2 (alunos elegíveis) = 20.
    $this->assertDatabaseHas('charges', [
        'school_class_id' => null,
        'partner_id' => $partner->id,
        'type' => 'monthly',
        'base_value' => 200.00,
        'charged_value' => 20.00,
        'active_count' => 2,
    ]);
    $this->assertDatabaseHas('charge_items', [
        'school_class_id' => $schoolClass->id,
        'month_index' => 1,
        'active_count' => 2,
        'installment_amount' => 20.00,
        'amount' => 20.00,
    ]);
    expect(DB::table('charge_enrollment')->sum('amount'))->toEqual('20.0000');

    Mail::assertSent(ChargeGeneratedMail::class, fn (ChargeGeneratedMail $mail) => $mail->charge->partner_id === $partner->id);
});

test('an invalid competência returns a validation error instead of a server error', function (string $referenceMonth) {
    fakeAsaas();

    $user = userWithRole('Financeiro');
    $billingModality = BillingModality::factory()->monthly()->create();
    $course = Course::factory()->create(['billing_modality_id' => $billingModality->id]);
    $schoolClass = SchoolClass::factory()->withDuration(10)->create(['course_id' => $course->id, 'start_date' => '2026-07-01']);
    Enrollment::factory()->create(['school_class_id' => $schoolClass->id, 'enrollment_date' => '2026-07-01']);

    $this->actingAs($user)
        ->from(route('classes.show', $schoolClass))
        ->post(route('charges.generate-from-class', $schoolClass), ['reference_month' => $referenceMonth])
        ->assertRedirect(route('classes.show', $schoolClass))
        ->assertSessionHasErrors('reference_month');

    expect(Charge::count())->toBe(0);
})->with(['Fechar', '13/2026', '2026-13', 'dezembro']);

test('a competência typed as mês/ano is accepted where the month picker falls back to text', function () {
    fakeAsaas();
    Mail::fake();

    $user = userWithRole('Financeiro');
    $billingModality = BillingModality::factory()->monthly()->create();
    $partner = Partner::factory()->create();
    $course = Course::factory()->create(['partner_id' => $partner->id, 'billing_modality_id' => $billingModality->id]);
    $schoolClass = SchoolClass::factory()->withDuration(10)->create(['course_id' => $course->id, 'start_date' => '2026-07-01']);
    Enrollment::factory()->create(['school_class_id' => $schoolClass->id, 'enrollment_date' => '2026-07-01']);

    $this->actingAs($user)
        ->post(route('charges.generate-from-class', $schoolClass), ['reference_month' => '7/2026'])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    expect(Charge::query()->where('partner_id', $partner->id)->sole()->reference_month->toDateString())->toBe('2026-07-01');
});

test('closing a competência without duration_months configured is blocked', function () {
    fakeAsaas();

    $user = userWithRole('Financeiro');
    $billingModality = BillingModality::factory()->monthly()->create();
    $course = Course::factory()->create(['billing_modality_id' => $billingModality->id]);
    $schoolClass = SchoolClass::factory()->create(['course_id' => $course->id]);
    Enrollment::factory()->create(['school_class_id' => $schoolClass->id]);

    $this->actingAs($user)
        ->post(route('charges.generate-from-class', $schoolClass), ['reference_month' => '2026-07'])
        ->assertRedirect();

    expect(Charge::count())->toBe(0);
});

test('closing a competência without any billable enrollment is blocked', function () {
    fakeAsaas();

    $user = userWithRole('Financeiro');
    $billingModality = BillingModality::factory()->monthly()->create();
    $course = Course::factory()->create(['billing_modality_id' => $billingModality->id]);
    $schoolClass = SchoolClass::factory()->withDuration(12)->create(['course_id' => $course->id, 'start_date' => '2026-07-01']);
    Enrollment::factory()->droppedOut()->create(['school_class_id' => $schoolClass->id]);

    $this->actingAs($user)
        ->post(route('charges.generate-from-class', $schoolClass), ['reference_month' => '2026-07'])
        ->assertRedirect();

    expect(Charge::count())->toBe(0);
});

test('closing the same competência twice for a school class is blocked', function () {
    fakeAsaas();
    Mail::fake();

    $user = userWithRole('Financeiro');
    $billingModality = BillingModality::factory()->monthly()->create();
    $course = Course::factory()->create(['billing_modality_id' => $billingModality->id]);
    $schoolClass = SchoolClass::factory()->withDuration(12)->create(['course_id' => $course->id, 'start_date' => '2026-07-01']);
    Enrollment::factory()->create(['school_class_id' => $schoolClass->id, 'enrollment_date' => '2026-07-01']);

    $this->actingAs($user)->post(route('charges.generate-from-class', $schoolClass), ['reference_month' => '2026-07']);
    $this->actingAs($user)
        ->post(route('charges.generate-from-class', $schoolClass), ['reference_month' => '2026-07'])
        ->assertRedirect();

    expect(Charge::count())->toBe(1);
    expect(ChargeItem::where('school_class_id', $schoolClass->id)->count())->toBe(1);
});

test('financeiro can edit a pending charge and it is recorded in history', function () {
    fakeAsaas();

    $user = userWithRole('Financeiro');
    $charge = Charge::factory()->create(['asaas_charge_id' => 'pay_123']);

    $this->actingAs($user)
        ->put(route('charges.update', $charge), [
            'charged_value' => 999.99,
            'due_date' => now()->addDays(5)->toDateString(),
        ])
        ->assertRedirect();

    expect((float) $charge->fresh()->charged_value)->toBe(999.99);
    $this->assertDatabaseHas('charge_histories', [
        'charge_id' => $charge->id,
        'user_id' => $user->id,
        'action' => 'edited',
    ]);
});

test('a paid charge cannot be edited', function () {
    $user = userWithRole('Financeiro');
    $charge = Charge::factory()->paid()->create();

    $this->actingAs($user)
        ->put(route('charges.update', $charge), [
            'charged_value' => 1,
            'due_date' => now()->toDateString(),
        ])
        ->assertForbidden();
});

test('financeiro can cancel a pending charge and it is recorded in history', function () {
    fakeAsaas();

    $user = userWithRole('Financeiro');
    $charge = Charge::factory()->create(['asaas_charge_id' => 'pay_123']);

    $this->actingAs($user)
        ->delete(route('charges.destroy', $charge))
        ->assertRedirect();

    expect($charge->fresh()->asaas_status)->toBe(ChargeAsaasStatus::Cancelled);
    $this->assertDatabaseHas('charge_histories', [
        'charge_id' => $charge->id,
        'user_id' => $user->id,
        'action' => 'cancelled',
    ]);
});

test('a paid charge cannot be cancelled', function () {
    $user = userWithRole('Financeiro');
    $charge = Charge::factory()->paid()->create();

    $this->actingAs($user)
        ->delete(route('charges.destroy', $charge))
        ->assertForbidden();
});

test('refreshing status pulls the current status from asaas', function () {
    Http::fake(['*' => Http::response(['id' => 'pay_123', 'status' => 'RECEIVED'])]);

    $user = userWithRole('Financeiro');
    $charge = Charge::factory()->create(['asaas_charge_id' => 'pay_123']);

    $this->actingAs($user)
        ->post(route('charges.refresh-status', $charge))
        ->assertRedirect();

    expect($charge->fresh()->asaas_status)->toBe(ChargeAsaasStatus::Paid);
});

test('financeiro can resend a charge notification to the partner notify_email', function () {
    Mail::fake();

    $user = userWithRole('Financeiro');
    $partner = Partner::factory()->create(['notify_email' => 'financeiro@parceiro.example']);
    $charge = Charge::factory()->create(['partner_id' => $partner->id]);

    $this->actingAs($user)
        ->post(route('charges.resend', $charge))
        ->assertRedirect();

    Mail::assertSent(ChargeGeneratedMail::class, fn (ChargeGeneratedMail $mail) => $mail->hasTo('financeiro@parceiro.example')
        && $mail->charge->is($charge));
});

test('resending a charge falls back to the partner main e-mail when there is no notify_email', function () {
    Mail::fake();

    $user = userWithRole('Financeiro');
    $partner = Partner::factory()->create(['notify_email' => null, 'email' => 'contato@parceiro.example']);
    $charge = Charge::factory()->create(['partner_id' => $partner->id]);

    $this->actingAs($user)
        ->post(route('charges.resend', $charge))
        ->assertRedirect();

    Mail::assertSent(ChargeGeneratedMail::class, fn (ChargeGeneratedMail $mail) => $mail->hasTo('contato@parceiro.example'));
});

test('operacional has no access to charges', function () {
    $user = userWithRole('Operacional');
    $charge = Charge::factory()->create();

    $this->actingAs($user)->get(route('charges.index'))->assertForbidden();
    $this->actingAs($user)->get(route('charges.edit', $charge))->assertForbidden();
});

test('consulta can view charges but cannot manage them', function () {
    $user = userWithRole('Consulta');
    $charge = Charge::factory()->create(['asaas_charge_id' => 'pay_123']);
    $enrollment = Enrollment::factory()->create();
    $schoolClass = SchoolClass::factory()->create();

    $this->actingAs($user)->get(route('charges.index'))->assertOk();
    $this->actingAs($user)->get(route('charges.edit', $charge))->assertOk();
    $this->actingAs($user)
        ->put(route('charges.update', $charge), ['charged_value' => 1, 'due_date' => now()->toDateString()])
        ->assertForbidden();
    $this->actingAs($user)->delete(route('charges.destroy', $charge))->assertForbidden();
    $this->actingAs($user)->post(route('charges.refresh-status', $charge))->assertForbidden();
    $this->actingAs($user)->post(route('charges.resend', $charge))->assertForbidden();
    $this->actingAs($user)->post(route('charges.generate-from-enrollment', $enrollment))->assertForbidden();
    $this->actingAs($user)
        ->post(route('charges.generate-from-class', $schoolClass), ['reference_month' => '2026-07'])
        ->assertForbidden();
});
