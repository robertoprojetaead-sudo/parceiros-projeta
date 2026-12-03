<?php

use App\Enums\CertificateStatus;
use App\Enums\EnrollmentStatus;
use App\Models\BillingModality;
use App\Models\Certificate;
use App\Models\Charge;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\SchoolClass;
use App\Models\Student;
use Database\Seeders\RolePermissionSeeder;

/**
 * A turma passou a ser a "pasta" que reúne matrícula e certificado num só
 * lugar — esses testes cobrem principalmente que o atalho de certificado
 * disparado a partir da turma mantém o usuário na própria página da turma
 * (back() usa o Referer), em vez de jogá-lo para a lista global de
 * Certificados.
 */
beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

test('guests are redirected to the login page', function () {
    $schoolClass = SchoolClass::factory()->create();

    $this->get(route('classes.show', $schoolClass))->assertRedirect(route('login'));
});

test('the roster shows enrollments with their certificate', function () {
    $user = userWithRole('Operacional');
    $course = Course::factory()->create(['billing_modality_id' => BillingModality::factory()->monthly()]);
    $schoolClass = SchoolClass::factory()->create(['course_id' => $course->id]);
    $student = Student::factory()->create(['full_name' => 'Maria da Silva']);
    $enrollment = Enrollment::factory()->create([
        'student_id' => $student->id,
        'school_class_id' => $schoolClass->id,
    ]);
    Certificate::factory()->create(['enrollment_id' => $enrollment->id, 'status' => CertificateStatus::Requested]);

    $this->actingAs($user)
        ->get(route('classes.show', $schoolClass))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('school-classes/Show')
            ->where('schoolClass.id', $schoolClass->id)
            ->has('schoolClass.enrollments', 1)
            ->where('schoolClass.enrollments.0.student.full_name', 'Maria da Silva')
            ->where('schoolClass.enrollments.0.certificate.status', CertificateStatus::Requested->value)
            ->has('studentOptions')
            ->has('courses'));
});

test('the school class page shows its monthly competências', function () {
    $user = userWithRole('Operacional');
    $course = Course::factory()->create(['billing_modality_id' => BillingModality::factory()->monthly()]);
    $schoolClass = SchoolClass::factory()->create(['course_id' => $course->id]);
    $charge = Charge::factory()->monthly()->paid()->create(['school_class_id' => $schoolClass->id]);

    $this->actingAs($user)
        ->get(route('classes.show', $schoolClass))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('school-classes/Show')
            ->has('schoolClass.charges', 1)
            ->where('schoolClass.charges.0.id', $charge->id)
            ->where('schoolClass.charges.0.asaas_status', 'paid'));
});

test('enrolling an existing student from the school class page returns to that page', function () {
    $user = userWithRole('Operacional');
    $schoolClass = SchoolClass::factory()->create();
    $student = Student::factory()->create();

    $this->actingAs($user)
        ->from(route('classes.show', $schoolClass))
        ->post(route('enrollments.store'), [
            'student_id' => $student->id,
            'school_class_id' => $schoolClass->id,
            'enrollment_date' => now()->toDateString(),
            'status' => 'active',
        ])
        ->assertRedirect(route('classes.show', $schoolClass));

    $this->assertDatabaseHas('enrollments', [
        'student_id' => $student->id,
        'school_class_id' => $schoolClass->id,
    ]);
});

test('enrolling a new student from the school class page creates the student and the enrollment', function () {
    $user = userWithRole('Operacional');
    $schoolClass = SchoolClass::factory()->create();

    $this->actingAs($user)
        ->from(route('classes.show', $schoolClass))
        ->post(route('enrollments.store'), [
            'new_student' => '1',
            'school_class_id' => $schoolClass->id,
            'enrollment_date' => now()->toDateString(),
            'status' => 'active',
            'full_name' => 'Joana Pereira',
            // Mascarado, como o StudentFields.vue realmente envia — cobre a
            // normalização em StoreEnrollmentRequest::prepareForValidation().
            'cpf' => '529.982.247-25',
        ])
        ->assertRedirect(route('classes.show', $schoolClass));

    $student = Student::query()->where('full_name', 'Joana Pereira')->firstOrFail();

    expect($student->cpf)->toBe('52998224725');

    $this->assertDatabaseHas('enrollments', [
        'student_id' => $student->id,
        'school_class_id' => $schoolClass->id,
    ]);
});

test('enrolling a new student with a duplicate cpf is rejected without creating an enrollment', function () {
    $user = userWithRole('Operacional');
    $schoolClass = SchoolClass::factory()->create();
    $existing = Student::factory()->create();

    $this->actingAs($user)
        ->from(route('classes.show', $schoolClass))
        ->post(route('enrollments.store'), [
            'new_student' => '1',
            'school_class_id' => $schoolClass->id,
            'enrollment_date' => now()->toDateString(),
            'status' => 'active',
            'full_name' => 'Outro Nome',
            'cpf' => $existing->cpf,
        ])
        ->assertSessionHasErrors('cpf');

    $this->assertDatabaseCount('enrollments', 0);
});

test('requesting a certificate from the school class page returns to that page', function () {
    $user = userWithRole('Operacional');
    $course = Course::factory()->create(['billing_modality_id' => BillingModality::factory()->monthly()]);
    $schoolClass = SchoolClass::factory()->create(['course_id' => $course->id]);
    $enrollment = Enrollment::factory()->create(['school_class_id' => $schoolClass->id]);
    Charge::factory()->monthly()->paid()->create(['school_class_id' => $schoolClass->id]);

    $this->actingAs($user)
        ->from(route('classes.show', $schoolClass))
        ->post(route('certificates.store'), ['enrollment_id' => $enrollment->id])
        ->assertRedirect(route('classes.show', $schoolClass));

    $this->assertDatabaseHas('certificates', [
        'enrollment_id' => $enrollment->id,
        'status' => CertificateStatus::Requested->value,
    ]);
});

test('requesting a certificate for a single-modality enrollment without a paid charge is blocked', function () {
    $user = userWithRole('Operacional');
    $course = Course::factory()->create(['billing_modality_id' => BillingModality::factory()->single()]);
    $schoolClass = SchoolClass::factory()->create(['course_id' => $course->id]);
    $enrollment = Enrollment::factory()->create(['school_class_id' => $schoolClass->id]);
    Charge::factory()->create(['enrollment_id' => $enrollment->id, 'type' => 'single']);

    $this->actingAs($user)
        ->from(route('classes.show', $schoolClass))
        ->post(route('certificates.store'), ['enrollment_id' => $enrollment->id])
        ->assertRedirect(route('classes.show', $schoolClass));

    $this->assertDatabaseMissing('certificates', ['enrollment_id' => $enrollment->id]);
});

test('requesting a certificate for a single-modality enrollment with a paid charge succeeds and links it', function () {
    $user = userWithRole('Operacional');
    $course = Course::factory()->create(['billing_modality_id' => BillingModality::factory()->single()]);
    $schoolClass = SchoolClass::factory()->create(['course_id' => $course->id]);
    $enrollment = Enrollment::factory()->create(['school_class_id' => $schoolClass->id]);
    $charge = Charge::factory()->paid()->create(['enrollment_id' => $enrollment->id, 'type' => 'single']);

    $this->actingAs($user)
        ->from(route('classes.show', $schoolClass))
        ->post(route('certificates.store'), ['enrollment_id' => $enrollment->id])
        ->assertRedirect(route('classes.show', $schoolClass));

    $certificate = Certificate::where('enrollment_id', $enrollment->id)->firstOrFail();
    expect($certificate->charge_id)->toBe($charge->id);
});

test('bulk certificate request creates a certificate for every enrollment covered by a paid group charge', function () {
    $user = userWithRole('Operacional');
    $course = Course::factory()->create(['billing_modality_id' => BillingModality::factory()->single()]);
    $schoolClass = SchoolClass::factory()->create(['course_id' => $course->id]);
    $enrollmentA = Enrollment::factory()->graduating()->create(['school_class_id' => $schoolClass->id]);
    $enrollmentB = Enrollment::factory()->graduating()->create(['school_class_id' => $schoolClass->id]);
    $charge = Charge::factory()->paid()->create(['type' => 'single']);
    $charge->enrollments()->attach([$enrollmentA->id, $enrollmentB->id]);

    $this->actingAs($user)
        ->post(route('certificates.store-bulk'), [
            'enrollment_ids' => [$enrollmentA->id, $enrollmentB->id],
        ])
        ->assertRedirect();

    $certificateA = Certificate::where('enrollment_id', $enrollmentA->id)->firstOrFail();
    $certificateB = Certificate::where('enrollment_id', $enrollmentB->id)->firstOrFail();

    expect($certificateA->charge_id)->toBe($charge->id);
    expect($certificateB->charge_id)->toBe($charge->id);
});

test('bulk certificate request skips enrollments without a paid charge or that already have a certificate', function () {
    $user = userWithRole('Operacional');
    $course = Course::factory()->create(['billing_modality_id' => BillingModality::factory()->single()]);
    $schoolClass = SchoolClass::factory()->create(['course_id' => $course->id]);

    $unpaid = Enrollment::factory()->graduating()->create(['school_class_id' => $schoolClass->id]);
    Charge::factory()->create(['enrollment_id' => $unpaid->id, 'type' => 'single']);

    $alreadyCertified = Enrollment::factory()->graduating()->create(['school_class_id' => $schoolClass->id]);
    $paidCharge = Charge::factory()->paid()->create(['enrollment_id' => $alreadyCertified->id, 'type' => 'single']);
    Certificate::factory()->create(['enrollment_id' => $alreadyCertified->id, 'charge_id' => $paidCharge->id]);

    $eligible = Enrollment::factory()->graduating()->create(['school_class_id' => $schoolClass->id]);
    Charge::factory()->paid()->create(['enrollment_id' => $eligible->id, 'type' => 'single']);

    $this->actingAs($user)
        ->post(route('certificates.store-bulk'), [
            'enrollment_ids' => [$unpaid->id, $alreadyCertified->id, $eligible->id],
        ])
        ->assertRedirect();

    expect(Certificate::count())->toBe(2);
    $this->assertDatabaseHas('certificates', ['enrollment_id' => $eligible->id]);
    $this->assertDatabaseMissing('certificates', ['enrollment_id' => $unpaid->id]);
});

test('bulk certificate request works for monthly-modality enrollments once the most recent competência is paid', function () {
    $user = userWithRole('Operacional');
    $course = Course::factory()->create(['billing_modality_id' => BillingModality::factory()->monthly()]);
    $schoolClass = SchoolClass::factory()->create(['course_id' => $course->id]);
    $enrollmentA = Enrollment::factory()->create(['school_class_id' => $schoolClass->id]);
    $enrollmentB = Enrollment::factory()->create(['school_class_id' => $schoolClass->id]);
    Charge::factory()->monthly()->paid()->create(['school_class_id' => $schoolClass->id]);

    $this->actingAs($user)
        ->post(route('certificates.store-bulk'), [
            'enrollment_ids' => [$enrollmentA->id, $enrollmentB->id],
        ])
        ->assertRedirect();

    expect(Certificate::count())->toBe(2);
});

test('bulk certificate request skips monthly-modality enrollments without a paid competência', function () {
    $user = userWithRole('Operacional');
    $course = Course::factory()->create(['billing_modality_id' => BillingModality::factory()->monthly()]);
    $schoolClass = SchoolClass::factory()->create(['course_id' => $course->id]);
    $enrollmentA = Enrollment::factory()->create(['school_class_id' => $schoolClass->id]);
    $enrollmentB = Enrollment::factory()->create(['school_class_id' => $schoolClass->id]);

    $this->actingAs($user)
        ->post(route('certificates.store-bulk'), [
            'enrollment_ids' => [$enrollmentA->id, $enrollmentB->id],
        ])
        ->assertRedirect();

    expect(Certificate::count())->toBe(0);
});

test('financeiro cannot request bulk certificates', function () {
    $user = userWithRole('Financeiro');
    $enrollment = Enrollment::factory()->create();

    $this->actingAs($user)
        ->post(route('certificates.store-bulk'), ['enrollment_ids' => [$enrollment->id]])
        ->assertForbidden();
});

test('operacional can change the status of multiple enrollments at once', function () {
    $user = userWithRole('Operacional');
    $schoolClass = SchoolClass::factory()->create();
    $enrollmentA = Enrollment::factory()->create(['school_class_id' => $schoolClass->id]);
    $enrollmentB = Enrollment::factory()->create(['school_class_id' => $schoolClass->id]);

    $this->actingAs($user)
        ->post(route('enrollments.update-status-bulk', $schoolClass), [
            'enrollment_ids' => [$enrollmentA->id, $enrollmentB->id],
            'status' => 'graduating',
        ])
        ->assertRedirect();

    expect($enrollmentA->fresh()->status)->toBe(EnrollmentStatus::Graduating);
    expect($enrollmentB->fresh()->status)->toBe(EnrollmentStatus::Graduating);
});

test('bulk status update is blocked when a selected enrollment belongs to another school class', function () {
    $user = userWithRole('Operacional');
    $schoolClass = SchoolClass::factory()->create();
    $otherClass = SchoolClass::factory()->create();
    $enrollmentA = Enrollment::factory()->create(['school_class_id' => $schoolClass->id]);
    $enrollmentOutside = Enrollment::factory()->create(['school_class_id' => $otherClass->id]);

    $this->actingAs($user)
        ->post(route('enrollments.update-status-bulk', $schoolClass), [
            'enrollment_ids' => [$enrollmentA->id, $enrollmentOutside->id],
            'status' => 'graduating',
        ])
        ->assertRedirect();

    expect($enrollmentA->fresh()->status)->toBe(EnrollmentStatus::Active);
    expect($enrollmentOutside->fresh()->status)->toBe(EnrollmentStatus::Active);
});

test('bulk status update rejects an invalid status value', function () {
    $user = userWithRole('Operacional');
    $schoolClass = SchoolClass::factory()->create();
    $enrollment = Enrollment::factory()->create(['school_class_id' => $schoolClass->id]);

    $this->actingAs($user)
        ->post(route('enrollments.update-status-bulk', $schoolClass), [
            'enrollment_ids' => [$enrollment->id],
            'status' => 'not-a-real-status',
        ])
        ->assertSessionHasErrors('status');
});

test('financeiro cannot bulk update enrollment status', function () {
    $user = userWithRole('Financeiro');
    $schoolClass = SchoolClass::factory()->create();
    $enrollment = Enrollment::factory()->create(['school_class_id' => $schoolClass->id]);

    $this->actingAs($user)
        ->post(route('enrollments.update-status-bulk', $schoolClass), [
            'enrollment_ids' => [$enrollment->id],
            'status' => 'graduating',
        ])
        ->assertForbidden();
});
