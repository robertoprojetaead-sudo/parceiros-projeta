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
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    Storage::fake('local');
});

test('guests are redirected to the login page', function () {
    $certificate = Certificate::factory()->create();

    $this->get(route('certificates.index'))->assertRedirect(route('login'));
    $this->get(route('certificates.create'))->assertRedirect(route('login'));
    $this->get(route('certificates.edit', $certificate))->assertRedirect(route('login'));
});

test('operacional can list, search and request certificates', function () {
    $user = userWithRole('Operacional');
    $student = Student::factory()->create(['full_name' => 'Maria da Silva']);
    $enrollment = Enrollment::factory()->create(['student_id' => $student->id]);
    Certificate::factory()->create(['enrollment_id' => $enrollment->id]);
    Certificate::factory()->create();

    $this->actingAs($user)
        ->get(route('certificates.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('certificates/Index')
            ->has('certificates.data', 2));

    $this->actingAs($user)
        ->get(route('certificates.index', ['q' => 'Maria']))
        ->assertInertia(fn ($page) => $page->has('certificates.data', 1));

    $course = Course::factory()->create(['billing_modality_id' => BillingModality::factory()->monthly()]);
    $schoolClass = SchoolClass::factory()->create(['course_id' => $course->id]);
    $newEnrollment = Enrollment::factory()->create(['school_class_id' => $schoolClass->id]);
    paidMonthlyChargeCovering([$newEnrollment]);

    $this->actingAs($user)
        ->from(route('certificates.create'))
        ->post(route('certificates.store'), ['enrollment_id' => $newEnrollment->id])
        ->assertRedirect(route('certificates.create'));

    $this->assertDatabaseHas('certificates', [
        'enrollment_id' => $newEnrollment->id,
        'status' => CertificateStatus::Requested->value,
        'requested_by' => $user->id,
    ]);
});

test('an enrollment cannot have two certificates', function () {
    $user = userWithRole('Operacional');
    $enrollment = Enrollment::factory()->create();
    Certificate::factory()->create(['enrollment_id' => $enrollment->id]);

    $this->actingAs($user)
        ->post(route('certificates.store'), ['enrollment_id' => $enrollment->id])
        ->assertSessionHasErrors('enrollment_id');
});

test('requesting a certificate for a monthly-modality enrollment without a paid competência is blocked', function () {
    $user = userWithRole('Operacional');
    $course = Course::factory()->create(['billing_modality_id' => BillingModality::factory()->monthly()]);
    $schoolClass = SchoolClass::factory()->create(['course_id' => $course->id]);
    $enrollment = Enrollment::factory()->create(['school_class_id' => $schoolClass->id]);

    $this->actingAs($user)
        ->post(route('certificates.store'), ['enrollment_id' => $enrollment->id])
        ->assertRedirect();

    $this->assertDatabaseMissing('certificates', ['enrollment_id' => $enrollment->id]);
});

test('requesting a certificate for a monthly-modality enrollment is blocked while the student has an open balance, even if the latest competência is paid', function () {
    $user = userWithRole('Operacional');
    $course = Course::factory()->create([
        'billing_modality_id' => BillingModality::factory()->monthly(),
        'total_value' => 2500,
        'certification_percentage' => 10,
    ]);
    $schoolClass = SchoolClass::factory()->create(['course_id' => $course->id]);
    $enrollment = Enrollment::factory()->create(['school_class_id' => $schoolClass->id]);

    // Parcela antiga em aberto + a mais recente paga: antes da Fase 1 isso liberava o certificado.
    paidMonthlyChargeCovering([$enrollment], '125.00', paid: false, referenceMonth: now()->subMonth()->startOfMonth()->toDateString());
    paidMonthlyChargeCovering([$enrollment], '125.00');

    $this->actingAs($user)
        ->post(route('certificates.store'), ['enrollment_id' => $enrollment->id])
        ->assertRedirect();

    $this->assertDatabaseMissing('certificates', ['enrollment_id' => $enrollment->id]);
});

test('requesting a certificate for a monthly-modality enrollment is blocked when one cent is still open', function () {
    $user = userWithRole('Operacional');
    $course = Course::factory()->create([
        'billing_modality_id' => BillingModality::factory()->monthly(),
        'total_value' => 2500,
        'certification_percentage' => 10,
    ]);
    $schoolClass = SchoolClass::factory()->create(['course_id' => $course->id]);
    $enrollment = Enrollment::factory()->create(['school_class_id' => $schoolClass->id]);
    paidMonthlyChargeCovering([$enrollment], '249.99');

    $this->actingAs($user)
        ->post(route('certificates.store'), ['enrollment_id' => $enrollment->id])
        ->assertRedirect();

    $this->assertDatabaseMissing('certificates', ['enrollment_id' => $enrollment->id]);
});

test('requesting a certificate for a monthly-modality enrollment succeeds once the full value is paid and links the most recent paid charge', function () {
    $user = userWithRole('Operacional');
    $course = Course::factory()->create([
        'billing_modality_id' => BillingModality::factory()->monthly(),
        'total_value' => 2500,
        'certification_percentage' => 10,
    ]);
    $schoolClass = SchoolClass::factory()->create(['course_id' => $course->id]);
    $enrollment = Enrollment::factory()->create(['school_class_id' => $schoolClass->id]);
    paidMonthlyChargeCovering([$enrollment], '200.0000', referenceMonth: now()->subMonth()->startOfMonth()->toDateString());
    $latest = paidMonthlyChargeCovering([$enrollment], '50.0000');

    $this->actingAs($user)
        ->post(route('certificates.store'), ['enrollment_id' => $enrollment->id])
        ->assertRedirect();

    $certificate = Certificate::where('enrollment_id', $enrollment->id)->firstOrFail();
    expect($certificate->charge_id)->toBe($latest->id);
});

test('certificates can be filtered by school class and status', function () {
    $user = userWithRole('Operacional');
    $classA = SchoolClass::factory()->create();
    $classB = SchoolClass::factory()->create();
    Certificate::factory()->issued()->create([
        'enrollment_id' => Enrollment::factory()->create(['school_class_id' => $classA->id])->id,
    ]);
    Certificate::factory()->create([
        'enrollment_id' => Enrollment::factory()->create(['school_class_id' => $classB->id])->id,
    ]);

    $this->actingAs($user)
        ->get(route('certificates.index', ['school_class_id' => $classA->id]))
        ->assertInertia(fn ($page) => $page->has('certificates.data', 1));

    $this->actingAs($user)
        ->get(route('certificates.index', ['status' => 'issued']))
        ->assertInertia(fn ($page) => $page->has('certificates.data', 1));
});

test('operacional can issue a requested certificate and generate a pdf snapshot', function () {
    $user = userWithRole('Operacional');
    $certificate = Certificate::factory()->create();

    $this->actingAs($user)
        ->post(route('certificates.issue', $certificate))
        ->assertRedirect();

    $certificate->refresh();
    expect($certificate->status)->toBe(CertificateStatus::Issued);
    expect($certificate->issued_at)->not->toBeNull();
    expect($certificate->student_name_snapshot)->not->toBeNull();
    expect($certificate->course_name_snapshot)->not->toBeNull();
    expect($certificate->file_path)->not->toBeNull();
    Storage::disk('local')->assertExists($certificate->file_path);
});

test('issuing the last pending certificate flags the school class as ready to complete', function () {
    $user = userWithRole('Operacional');
    $schoolClass = SchoolClass::factory()->inProgress()->create();

    $alreadyDone = Enrollment::factory()->graduating()->create(['school_class_id' => $schoolClass->id]);
    Certificate::factory()->issued()->create(['enrollment_id' => $alreadyDone->id]);

    $lastEnrollment = Enrollment::factory()->graduating()->create(['school_class_id' => $schoolClass->id]);
    $certificate = Certificate::factory()->create(['enrollment_id' => $lastEnrollment->id]);

    $this->actingAs($user)
        ->post(route('certificates.issue', $certificate))
        ->assertRedirect()
        ->assertInertiaFlash('classReadyToComplete.id', $schoolClass->id);
});

test('issuing a certificate does not flag the school class while another enrollment still has no certificate', function () {
    $user = userWithRole('Operacional');
    $schoolClass = SchoolClass::factory()->inProgress()->create();

    Enrollment::factory()->graduating()->create(['school_class_id' => $schoolClass->id]);
    $certificate = Certificate::factory()->create([
        'enrollment_id' => Enrollment::factory()->graduating()->create(['school_class_id' => $schoolClass->id])->id,
    ]);

    $this->actingAs($user)
        ->post(route('certificates.issue', $certificate))
        ->assertRedirect()
        ->assertInertiaFlashMissing('classReadyToComplete');
});

test('dropped out and on hold enrollments do not block the ready to complete flag', function () {
    $user = userWithRole('Operacional');
    $schoolClass = SchoolClass::factory()->inProgress()->create();

    Enrollment::factory()->droppedOut()->create(['school_class_id' => $schoolClass->id]);
    Enrollment::factory()->create(['school_class_id' => $schoolClass->id, 'status' => EnrollmentStatus::OnHold]);

    $lastEnrollment = Enrollment::factory()->graduating()->create(['school_class_id' => $schoolClass->id]);
    $certificate = Certificate::factory()->create(['enrollment_id' => $lastEnrollment->id]);

    $this->actingAs($user)
        ->post(route('certificates.issue', $certificate))
        ->assertRedirect()
        ->assertInertiaFlash('classReadyToComplete.id', $schoolClass->id);
});

test('an already issued certificate cannot be issued again', function () {
    $user = userWithRole('Operacional');
    $certificate = Certificate::factory()->issued()->create();

    $this->actingAs($user)
        ->post(route('certificates.issue', $certificate))
        ->assertRedirect();

    expect($certificate->fresh()->issued_at)->toEqual($certificate->issued_at);
});

test('operacional can cancel a certificate', function () {
    $user = userWithRole('Operacional');
    $certificate = Certificate::factory()->create();

    $this->actingAs($user)
        ->post(route('certificates.cancel', $certificate))
        ->assertRedirect();

    expect($certificate->fresh()->status)->toBe(CertificateStatus::Cancelled);
});

test('an issued certificate can be downloaded', function () {
    $user = userWithRole('Operacional');
    $certificate = Certificate::factory()->create();
    $this->actingAs($user)->post(route('certificates.issue', $certificate));

    $this->actingAs($user)
        ->get(route('certificates.download', $certificate->fresh()))
        ->assertOk();
});

test('a requested certificate cannot be downloaded', function () {
    $user = userWithRole('Operacional');
    $certificate = Certificate::factory()->create();

    $this->actingAs($user)
        ->get(route('certificates.download', $certificate))
        ->assertNotFound();
});

test('operacional can delete a certificate without a charge', function () {
    $user = userWithRole('Operacional');
    $certificate = Certificate::factory()->create();

    $this->actingAs($user)
        ->delete(route('certificates.destroy', $certificate))
        ->assertRedirect(route('certificates.index'));

    $this->assertDatabaseMissing('certificates', ['id' => $certificate->id]);
});

test('a certificate with a charge cannot be deleted', function () {
    $user = userWithRole('Operacional');
    $certificate = Certificate::factory()->create();
    $charge = Charge::factory()->create();
    $certificate->update(['charge_id' => $charge->id]);

    $this->actingAs($user)
        ->delete(route('certificates.destroy', $certificate))
        ->assertRedirect();

    $this->assertDatabaseHas('certificates', ['id' => $certificate->id]);
});

test('consulta can view certificates but cannot create, issue, cancel or delete', function () {
    $user = userWithRole('Consulta');
    $certificate = Certificate::factory()->create();

    $this->actingAs($user)->get(route('certificates.index'))->assertOk();
    $this->actingAs($user)->get(route('certificates.create'))->assertForbidden();
    $this->actingAs($user)->post(route('certificates.store'), [])->assertForbidden();
    $this->actingAs($user)->post(route('certificates.issue', $certificate))->assertForbidden();
    $this->actingAs($user)->post(route('certificates.cancel', $certificate))->assertForbidden();
    $this->actingAs($user)->delete(route('certificates.destroy', $certificate))->assertForbidden();
});
