<?php

use App\Enums\ChargeAsaasStatus;
use App\Enums\ChargeHistoryAction;
use App\Enums\EnrollmentStatus;
use App\Mail\ChargeGeneratedMail;
use App\Mail\MonthlyCompetenciesReportMail;
use App\Models\BillingModality;
use App\Models\Certificate;
use App\Models\Charge;
use App\Models\ChargeItem;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Partner;
use App\Models\SchoolClass;
use App\Services\Billing\EnrollmentStatusChanger;
use App\Services\Billing\Money;
use App\Services\Charges\ChargeHoldPolicy;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

/**
 * Fase 1 — base financeira: boleto único por instituição, acerto final,
 * retenção e trava do certificado por saldo.
 */
beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    Mail::fake();
    fakeAsaasForBilling();
});

afterEach(function () {
    Carbon::setTestNow();
});

function fakeAsaasForBilling(): void
{
    Http::fake(function (ClientRequest $request) {
        if (str_contains($request->url(), '/notifications')) {
            return $request->method() === 'GET'
                ? Http::response(['data' => []])
                : Http::response(['id' => 'not_1', 'enabled' => false]);
        }

        if (str_contains($request->url(), '/customers')) {
            return Http::response(['id' => 'cus_123']);
        }

        if ($request->method() === 'DELETE') {
            return Http::response(['deleted' => true]);
        }

        if ($GLOBALS['asaasPaymentsFail'] ?? false) {
            return Http::response(['errors' => [['description' => 'Indisponível']]], 500);
        }

        return Http::response([
            'id' => 'pay_'.uniqid(),
            'status' => 'PENDING',
            'invoiceUrl' => 'https://sandbox.asaas.com/i/pay',
        ]);
    });
}

function monthlyCourse(Partner $partner, float $value = 2500, float $percentage = 10): Course
{
    return Course::factory()->create([
        'partner_id' => $partner->id,
        'billing_modality_id' => BillingModality::factory()->monthly(),
        'total_value' => $value,
        'certification_percentage' => $percentage,
    ]);
}

function enroll(SchoolClass $schoolClass, string $date, EnrollmentStatus $status = EnrollmentStatus::Active): Enrollment
{
    $enrollment = Enrollment::factory()->create([
        'school_class_id' => $schoolClass->id,
        'enrollment_date' => $date,
        'status' => $status,
    ]);

    app(EnrollmentStatusChanger::class)->recordInitial($enrollment);

    return $enrollment;
}

function changeStatus(Enrollment $enrollment, EnrollmentStatus $status, string $effectiveDate): void
{
    app(EnrollmentStatusChanger::class)->change($enrollment->fresh(), $status, Carbon::parse($effectiveDate), null, 'teste');
}

/** Roda o fechamento automático da competência $month (Y-m). */
function closeCompetence(string $month): void
{
    Carbon::setTestNow(Carbon::parse($month.'-01')->addMonthNoOverflow()->setTime(2, 0));
    test()->artisan('charges:close-monthly-competencies')->assertSuccessful();
}

function consolidatedCharge(Partner $partner, string $month): ?Charge
{
    return Charge::query()
        ->where('partner_id', $partner->id)
        ->whereNull('school_class_id')
        ->whereDate('reference_month', $month.'-01')
        ->first();
}

function paidByEnrollment(Enrollment $enrollment): int
{
    return DB::table('charge_enrollment')
        ->where('enrollment_id', $enrollment->id)
        ->pluck('amount')
        ->sum(fn ($amount) => Money::decimalToFractions((string) $amount));
}

test('spec scenario: 10 students, 2 leave in February, 3 join in March, 12 months, R$ 250 per student', function () {
    userWithRole('Financeiro');
    $partner = Partner::factory()->create();
    $schoolClass = SchoolClass::factory()->inProgress()->withDuration(12)->create([
        'course_id' => monthlyCourse($partner)->id,
        'start_date' => '2027-01-01',
    ]);

    $originals = collect(range(1, 10))->map(fn () => enroll($schoolClass, '2027-01-04'));
    $dropouts = $originals->take(2);
    $newcomers = collect();

    $expectedBills = [
        '2027-01' => '208.33', '2027-02' => '166.67', '2027-03' => '229.17', '2027-04' => '229.17',
        '2027-05' => '229.17', '2027-06' => '229.17', '2027-07' => '229.17', '2027-08' => '229.17',
        '2027-09' => '229.17', '2027-10' => '229.17', '2027-11' => '229.17', '2027-12' => '354.14',
    ];

    foreach ($expectedBills as $month => $expected) {
        if ($month === '2027-02') {
            $dropouts->each(fn ($enrollment) => changeStatus($enrollment, EnrollmentStatus::DroppedOut, '2027-02-10'));
        }

        if ($month === '2027-03') {
            $newcomers = collect(range(1, 3))->map(fn () => enroll($schoolClass, '2027-03-03'));
        }

        closeCompetence($month);
        $charge = consolidatedCharge($partner, $month);

        expect($charge)->not->toBeNull()
            ->and($charge->charged_value)->toBe($expected, "boleto de {$month}");

        // Março: +37,5% e 3 alunos a mais → retido até alguém confirmar.
        if ($charge->isAwaitingRelease()) {
            expect($month)->toBe('2027-03');
            $this->actingAs(userWithRole('Financeiro'))
                ->post(route('charges.release', $charge))
                ->assertRedirect();
            $charge->refresh();
        }

        expect($charge->asaas_charge_id)->not->toBeNull();
        $charge->update(['asaas_status' => ChargeAsaasStatus::Paid]);
    }

    $december = consolidatedCharge($partner, '2027-12');
    $finalItem = $december->items->first();

    expect($finalItem->is_final)->toBeTrue()
        ->and($finalItem->installment_amount)->toBe('229.17')
        ->and($finalItem->settlement_amount)->toBe('124.97')
        ->and(Charge::where('partner_id', $partner->id)->sum('charged_value'))->toEqual('2791.67');

    $graduates = $originals->slice(2)->merge($newcomers);
    expect($graduates)->toHaveCount(11);

    foreach ($graduates as $enrollment) {
        expect(abs(paidByEnrollment($enrollment) - 250_0000))->toBeLessThan(Money::FRACTIONS_PER_CENT / 2);
    }

    // Os 2 desistentes pagaram só janeiro: R$ 41,67 juntos, sem devolução.
    expect(Money::divRound($dropouts->sum(fn ($enrollment) => paidByEnrollment($enrollment)), 100))->toBe(4167);

    // Com tudo pago, o certificado sai para os concluintes...
    $this->actingAs(userWithRole('Operacional'))
        ->post(route('certificates.store-bulk'), ['enrollment_ids' => $graduates->pluck('id')->all()])
        ->assertRedirect();
    expect(Certificate::count())->toBe(11);
});

test('the certificate is blocked while the final settlement is unpaid', function () {
    $partner = Partner::factory()->create();
    $schoolClass = SchoolClass::factory()->inProgress()->withDuration(2)->create([
        'course_id' => monthlyCourse($partner)->id,
        'start_date' => '2027-01-01',
    ]);
    $early = enroll($schoolClass, '2027-01-04');
    closeCompetence('2027-01');
    consolidatedCharge($partner, '2027-01')->update(['asaas_status' => ChargeAsaasStatus::Paid]);

    $late = enroll($schoolClass, '2027-02-01');
    closeCompetence('2027-02');
    $final = consolidatedCharge($partner, '2027-02');

    // 250 ÷ 2 × 2 = 250 de parcela + acerto do aluno que entrou no 2º mês (125).
    expect($final->charged_value)->toBe('375.00')
        ->and($final->settlement_amount)->toBe('125.00');

    $operacional = userWithRole('Operacional');
    $this->actingAs($operacional)->post(route('certificates.store'), ['enrollment_id' => $late->id]);
    $this->actingAs($operacional)->post(route('certificates.store'), ['enrollment_id' => $early->id]);
    expect(Certificate::count())->toBe(0);

    $final->update(['asaas_status' => ChargeAsaasStatus::Paid]);

    $this->actingAs($operacional)->post(route('certificates.store'), ['enrollment_id' => $late->id]);
    $this->actingAs($operacional)->post(route('certificates.store'), ['enrollment_id' => $early->id]);
    expect(Certificate::count())->toBe(2)
        ->and(Certificate::where('enrollment_id', $late->id)->value('charge_id'))->toBe($final->id);
});

test('one boleto per institution per competência sums every monthly class with its own percentage', function () {
    $partner = Partner::factory()->create();
    $classA = SchoolClass::factory()->inProgress()->withDuration(10)->create([
        'course_id' => monthlyCourse($partner, 1000, 10)->id,
        'start_date' => '2027-01-01',
    ]);
    $classB = SchoolClass::factory()->inProgress()->withDuration(5)->create([
        'course_id' => monthlyCourse($partner, 3000, 5)->id,
        'start_date' => '2027-01-01',
    ]);
    enroll($classA, '2027-01-02');
    enroll($classA, '2027-01-02');
    enroll($classB, '2027-01-02');

    $otherPartner = Partner::factory()->create();
    $otherClass = SchoolClass::factory()->inProgress()->withDuration(10)->create([
        'course_id' => monthlyCourse($otherPartner, 1000, 10)->id,
        'start_date' => '2027-01-01',
    ]);
    enroll($otherClass, '2027-01-02');

    closeCompetence('2027-01');

    // A: 100 ÷ 10 × 2 = 20; B: 150 ÷ 5 × 1 = 30.
    $charge = consolidatedCharge($partner, '2027-01');
    expect($charge->charged_value)->toBe('50.00')
        ->and($charge->active_count)->toBe(3)
        ->and($charge->items)->toHaveCount(2)
        ->and($charge->course_id)->toBeNull()
        ->and(consolidatedCharge($otherPartner, '2027-01')->charged_value)->toBe('10.00')
        ->and(Charge::count())->toBe(2);

    Http::assertSent(fn (ClientRequest $request) => str_contains($request->url(), '/payments')
        && $request['value'] == 50
        && $request['description'] === 'Comp 01/2027 | Cursos 2 | Turmas 2 | Ativos 3 | Entradas 3 | Saidas 0 | Trancados 0 | Parcela 50,00 | Acerto 0,00 | Total 50,00');

    expect($charge->asaas_description)->toStartWith('Comp 01/2027 | Cursos 2');

    Mail::assertSent(ChargeGeneratedMail::class, 2);

    // Rodar de novo no mesmo mês não duplica.
    test()->artisan('charges:close-monthly-competencies')->assertSuccessful();
    expect(Charge::count())->toBe(2);
});

test('students count by the effective date of their status: who leaves in the month stops paying, who joins starts paying', function () {
    $partner = Partner::factory()->create();
    $schoolClass = SchoolClass::factory()->inProgress()->withDuration(10)->create([
        'course_id' => monthlyCourse($partner, 1000, 10)->id,
        'start_date' => '2027-01-01',
    ]);
    $leaving = enroll($schoolClass, '2027-01-02');
    enroll($schoolClass, '2027-01-02');
    closeCompetence('2027-01');

    changeStatus($leaving, EnrollmentStatus::DroppedOut, '2027-02-20');
    enroll($schoolClass, '2027-02-25');
    // Saída registrada com data futura ainda não vale em fevereiro.
    $leavingLater = enroll($schoolClass, '2027-01-02');
    changeStatus($leavingLater, EnrollmentStatus::DroppedOut, '2027-03-05');

    closeCompetence('2027-02');

    $item = consolidatedCharge($partner, '2027-02')->items->first();
    expect($item->active_count)->toBe(3)
        ->and($item->entries_count)->toBe(1)
        ->and($item->exits_count)->toBe(1)
        ->and(DB::table('charge_enrollment')->where('charge_item_id', $item->id)->where('enrollment_id', $leaving->id)->exists())->toBeFalse();
});

test('a boleto that varies 30% or more with 3 or more students of difference is held and not sent to Asaas', function () {
    userWithRole('Financeiro');
    $partner = Partner::factory()->create();
    $schoolClass = SchoolClass::factory()->inProgress()->withDuration(10)->create([
        'course_id' => monthlyCourse($partner, 1000, 10)->id,
        'start_date' => '2027-01-01',
    ]);
    collect(range(1, 5))->each(fn () => enroll($schoolClass, '2027-01-02'));
    closeCompetence('2027-01');

    collect(range(1, 3))->each(fn () => enroll($schoolClass, '2027-02-02'));
    closeCompetence('2027-02');

    $held = consolidatedCharge($partner, '2027-02');
    expect($held->isAwaitingRelease())->toBeTrue()
        ->and($held->asaas_charge_id)->toBeNull()
        ->and($held->previous_charged_value)->toBe('50.00')
        ->and($held->hold_reasons[0])->toContain('Variação de 60,0%');

    Mail::assertSent(MonthlyCompetenciesReportMail::class, fn ($mail) => count($mail->held) === 1 && count($mail->closed) === 0);

    // Faixa vermelha no painel e na lista de cobranças.
    $financeiro = userWithRole('Financeiro');
    $this->actingAs($financeiro)->get(route('dashboard'))
        ->assertInertia(fn ($page) => $page->has('heldCharges', 1));
    $this->actingAs($financeiro)->get(route('charges.index'))
        ->assertInertia(fn ($page) => $page->has('heldCharges', 1));

    // Não pode ser editado nem reenviado enquanto retido.
    $this->actingAs($financeiro)
        ->put(route('charges.update', $held), ['charged_value' => 10, 'due_date' => '2027-03-20']);
    expect($held->fresh()->charged_value)->toBe('80.00');

    // Confirmar envia ao Asaas e notifica a instituição.
    $this->actingAs($financeiro)->post(route('charges.release', $held))->assertRedirect();
    $held->refresh();
    expect($held->isAwaitingRelease())->toBeFalse()
        ->and($held->asaas_charge_id)->not->toBeNull()
        ->and($held->released_by)->toBe($financeiro->id);
});

test('a big variation without 3 students of difference is not held', function () {
    $partner = Partner::factory()->create();
    $schoolClass = SchoolClass::factory()->inProgress()->withDuration(10)->create([
        'course_id' => monthlyCourse($partner, 1000, 10)->id,
        'start_date' => '2027-01-01',
    ]);
    enroll($schoolClass, '2027-01-02');
    enroll($schoolClass, '2027-01-02');
    closeCompetence('2027-01');

    // 2 → 4 alunos: +100%, mas só 2 de diferença.
    enroll($schoolClass, '2027-02-02');
    enroll($schoolClass, '2027-02-02');
    closeCompetence('2027-02');

    expect(consolidatedCharge($partner, '2027-02')->isAwaitingRelease())->toBeFalse();
});

test('the hold policy holds a zero boleto and measures the variation in students, not in value', function () {
    $policy = app(ChargeHoldPolicy::class);

    expect($policy->reasons(0, 0, 5000, 5))->not->toBeEmpty()
        ->and($policy->reasons(8000, 8, null, null))->toBeEmpty()
        // 10 → 13 alunos: 30% e 3 de diferença.
        ->and($policy->reasons(6500, 13, 5000, 10))->not->toBeEmpty()
        // 10 → 12 alunos: só 2 de diferença.
        ->and($policy->reasons(6500, 12, 5000, 10))->toBeEmpty()
        // 11 → 14 alunos: 3 de diferença, mas 27%.
        ->and($policy->reasons(6500, 14, 5000, 11))->toBeEmpty()
        // Valor triplica (acerto final), mesmos alunos: não retém.
        ->and($policy->reasons(15000, 10, 5000, 10))->toBeEmpty();

    config(['services.billing.hold_variation_percent' => 50]);
    expect($policy->reasons(6500, 13, 5000, 10))->toBeEmpty();
});

test('locked students count as exits and are shown separately in the hold reason', function () {
    userWithRole('Financeiro');
    $partner = Partner::factory()->create();
    $schoolClass = SchoolClass::factory()->inProgress()->withDuration(10)->create([
        'course_id' => monthlyCourse($partner, 1000, 10)->id,
        'start_date' => '2027-01-01',
    ]);
    $enrollments = collect(range(1, 10))->map(fn () => enroll($schoolClass, '2027-01-02'));
    closeCompetence('2027-01');

    $enrollments->take(3)->each(fn ($enrollment) => changeStatus($enrollment, EnrollmentStatus::OnHold, '2027-02-10'));
    changeStatus($enrollments[3], EnrollmentStatus::DroppedOut, '2027-02-12');
    closeCompetence('2027-02');

    $held = consolidatedCharge($partner, '2027-02');
    $item = $held->items->first();

    expect($held->isAwaitingRelease())->toBeTrue()
        ->and($held->hold_reasons[0])->toContain('Variação de 40,0% nos alunos ativos')
        ->and($held->hold_reasons[0])->toContain('Saídas: 4 (evadidos: 1, trancados: 3)')
        ->and($item->exits_count)->toBe(4)
        ->and($item->on_hold_exits_count)->toBe(3)
        ->and($item->movements)->toHaveCount(4)
        ->and($item->movements->where('status_at_close', EnrollmentStatus::OnHold))->toHaveCount(3);

    // Destrancar conta como entrada no mês seguinte.
    $this->actingAs(userWithRole('Financeiro'))->post(route('charges.release', $held));
    changeStatus($enrollments[0], EnrollmentStatus::Active, '2027-03-05');
    closeCompetence('2027-03');

    $march = consolidatedCharge($partner, '2027-03')->items->first();
    expect($march->entries_count)->toBe(1)
        ->and($march->movements->first()->enrollment_id)->toBe($enrollments[0]->id);
});

test('the final settlement month is not held just because the value goes up', function () {
    $partner = Partner::factory()->create();
    $schoolClass = SchoolClass::factory()->inProgress()->withDuration(2)->create([
        'course_id' => monthlyCourse($partner, 1000, 10)->id,
        'start_date' => '2027-01-01',
    ]);
    collect(range(1, 12))->each(fn () => enroll($schoolClass, '2027-01-02'));
    closeCompetence('2027-01');

    // 12 → 15 alunos (25%) no último mês: o acerto cobra o valor inteiro dos
    // 3 novos e o boleto sobe 50% (R$ 600 → R$ 900), mas os alunos não
    // variam 30%: não retém.
    collect(range(1, 3))->each(fn () => enroll($schoolClass, '2027-02-02'));
    closeCompetence('2027-02');

    $charge = consolidatedCharge($partner, '2027-02');
    expect($charge->charged_value)->toBe('900.00')
        ->and($charge->isAwaitingRelease())->toBeFalse();
});

test('a held boleto can be recalculated after fixing the enrollments', function () {
    userWithRole('Financeiro');
    $partner = Partner::factory()->create();
    $schoolClass = SchoolClass::factory()->inProgress()->withDuration(10)->create([
        'course_id' => monthlyCourse($partner, 1000, 10)->id,
        'start_date' => '2027-01-01',
    ]);
    $enrollments = collect(range(1, 10))->map(fn () => enroll($schoolClass, '2027-01-02'));
    closeCompetence('2027-01');

    // Trancamento lançado por engano em 4 alunos: o boleto fica retido.
    $enrollments->take(4)->each(fn ($enrollment) => changeStatus($enrollment, EnrollmentStatus::OnHold, '2027-02-10'));
    closeCompetence('2027-02');
    $held = consolidatedCharge($partner, '2027-02');
    expect($held->isAwaitingRelease())->toBeTrue();

    // O Financeiro corrige as matrículas e recalcula.
    $enrollments->take(4)->each(fn ($enrollment) => changeStatus($enrollment, EnrollmentStatus::Active, '2027-02-10'));
    $financeiro = userWithRole('Financeiro');

    $this->actingAs(userWithRole('Consulta'))
        ->post(route('charges.recalculate', $held))
        ->assertForbidden();

    $response = $this->actingAs($financeiro)->post(route('charges.recalculate', $held));

    $held->refresh();
    $new = Charge::query()->where('partner_id', $partner->id)->where('asaas_status', '!=', ChargeAsaasStatus::Cancelled)->whereDate('reference_month', '2027-02-01')->sole();
    $response->assertRedirect(route('charges.edit', $new));

    expect($held->asaas_status)->toBe(ChargeAsaasStatus::Cancelled)
        ->and($held->histories()->first()->action)->toBe(ChargeHistoryAction::Recalculated)
        ->and($new->isAwaitingRelease())->toBeFalse()
        ->and($new->active_count)->toBe(10)
        ->and($new->asaas_charge_id)->not->toBeNull();
});

test('a recalculation that fails at Asaas keeps the held boleto', function () {
    userWithRole('Financeiro');
    $partner = Partner::factory()->create();
    $schoolClass = SchoolClass::factory()->inProgress()->withDuration(10)->create([
        'course_id' => monthlyCourse($partner, 1000, 10)->id,
        'start_date' => '2027-01-01',
    ]);
    collect(range(1, 5))->each(fn () => enroll($schoolClass, '2027-01-02'));
    closeCompetence('2027-01');
    collect(range(1, 3))->each(fn () => enroll($schoolClass, '2027-02-02'));
    closeCompetence('2027-02');
    $held = consolidatedCharge($partner, '2027-02');

    // Sem correção, o recálculo continua retido: nada vai ao Asaas.
    $this->actingAs(userWithRole('Financeiro'))->post(route('charges.recalculate', $held));
    $again = Charge::query()->where('partner_id', $partner->id)->awaitingRelease()->sole();
    expect($again->id)->not->toBe($held->id)
        ->and($again->asaas_charge_id)->toBeNull();

    // Um boleto não retido não pode ser recalculado.
    $this->actingAs(userWithRole('Financeiro'))->post(route('charges.release', $again));
    $this->actingAs(userWithRole('Financeiro'))->post(route('charges.recalculate', $again->fresh()));
    expect($again->fresh()->asaas_status)->toBe(ChargeAsaasStatus::Pending);

    // Falha no Asaas durante o recálculo: o retido volta como estava.
    $third = Charge::factory()->monthly()->create([
        'partner_id' => $partner->id,
        'course_id' => null,
        'reference_month' => '2027-03-01',
        'held_at' => now(),
        'hold_reasons' => ['teste'],
    ]);
    $GLOBALS['asaasPaymentsFail'] = true;
    $this->actingAs(userWithRole('Financeiro'))->post(route('charges.recalculate', $third));
    $GLOBALS['asaasPaymentsFail'] = false;

    expect($third->fresh()->isAwaitingRelease())->toBeTrue()
        ->and($third->histories()->count())->toBe(0);
});

test('a held boleto can be cancelled without calling Asaas, and consulta cannot release it', function () {
    $partner = Partner::factory()->create();
    $charge = Charge::factory()->monthly()->create([
        'partner_id' => $partner->id,
        'course_id' => null,
        'held_at' => now(),
        'hold_reasons' => ['teste'],
    ]);

    $this->actingAs(userWithRole('Consulta'))
        ->post(route('charges.release', $charge))
        ->assertForbidden();

    Http::fake();
    $this->actingAs(userWithRole('Financeiro'))
        ->delete(route('charges.destroy', $charge))
        ->assertRedirect();

    expect($charge->fresh()->asaas_status)->toBe(ChargeAsaasStatus::Cancelled);
    Http::assertNothingSent();
});

test('a class without start date keeps paying the installment and is reported to fix', function () {
    userWithRole('Financeiro');
    $partner = Partner::factory()->create();
    $schoolClass = SchoolClass::factory()->inProgress()->withDuration(10)->create([
        'course_id' => monthlyCourse($partner, 1000, 10)->id,
        'start_date' => null,
    ]);
    enroll($schoolClass, '2027-01-02');

    closeCompetence('2027-01');

    expect(consolidatedCharge($partner, '2027-01')->charged_value)->toBe('10.00');
    Mail::assertSent(MonthlyCompetenciesReportMail::class, fn ($mail) => count($mail->failed) === 1 && count($mail->closed) === 1);
});

test('an Asaas failure does not leave an orphan boleto behind', function () {
    userWithRole('Financeiro');
    $partner = Partner::factory()->create();
    $schoolClass = SchoolClass::factory()->inProgress()->withDuration(10)->create([
        'course_id' => monthlyCourse($partner, 1000, 10)->id,
        'start_date' => '2027-01-01',
    ]);
    enroll($schoolClass, '2027-01-02');

    $GLOBALS['asaasPaymentsFail'] = true;
    closeCompetence('2027-01');
    $GLOBALS['asaasPaymentsFail'] = false;

    expect(Charge::count())->toBe(0)
        ->and(ChargeItem::count())->toBe(0)
        ->and(DB::table('charge_enrollment')->count())->toBe(0);
});
