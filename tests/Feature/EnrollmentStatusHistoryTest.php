<?php

use App\Enums\ChargeType;
use App\Enums\EnrollmentStatus;
use App\Models\BillingModality;
use App\Models\Charge;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\EnrollmentStatusHistory;
use App\Models\SchoolClass;
use App\Models\Student;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

test('enrolling a student records the initial status in the history', function () {
    $user = userWithRole('Operacional');
    $student = Student::factory()->create();
    $schoolClass = SchoolClass::factory()->create();

    $this->actingAs($user)->post(route('enrollments.store'), [
        'student_id' => $student->id,
        'school_class_id' => $schoolClass->id,
        'enrollment_date' => '2027-03-03',
        'status' => EnrollmentStatus::Active->value,
    ])->assertRedirect();

    $history = EnrollmentStatusHistory::sole();
    expect($history->from_status)->toBeNull()
        ->and($history->to_status)->toBe(EnrollmentStatus::Active)
        ->and($history->effective_date->toDateString())->toBe('2027-03-03')
        ->and($history->student_id)->toBe($student->id)
        ->and($history->school_class_id)->toBe($schoolClass->id)
        ->and($history->recorded_by)->toBe($user->id);
});

test('changing a status records previous and new status, effective date, who and why', function () {
    $user = userWithRole('Operacional');
    $enrollment = Enrollment::factory()->create(['enrollment_date' => '2027-01-02']);

    $this->actingAs($user)->put(route('enrollments.update', $enrollment), [
        'student_id' => $enrollment->student_id,
        'school_class_id' => $enrollment->school_class_id,
        'enrollment_date' => '2027-01-02',
        'status' => EnrollmentStatus::DroppedOut->value,
        'status_effective_date' => '2027-02-10',
        'status_reason' => 'Mudou de cidade',
    ])->assertRedirect();

    expect($enrollment->fresh()->status)->toBe(EnrollmentStatus::DroppedOut);

    // Matrícula antiga sem histórico: ganha a linha inicial antes da mudança.
    $histories = EnrollmentStatusHistory::orderBy('id')->get();
    expect($histories)->toHaveCount(2)
        ->and($histories[0]->to_status)->toBe(EnrollmentStatus::Active)
        ->and($histories[0]->effective_date->toDateString())->toBe('2027-01-02')
        ->and($histories[1]->from_status)->toBe(EnrollmentStatus::Active)
        ->and($histories[1]->to_status)->toBe(EnrollmentStatus::DroppedOut)
        ->and($histories[1]->effective_date->toDateString())->toBe('2027-02-10')
        ->and($histories[1]->recorded_by)->toBe($user->id)
        ->and($histories[1]->reason)->toBe('Mudou de cidade');
});

test('saving an enrollment without changing its status does not add history', function () {
    $user = userWithRole('Operacional');
    $enrollment = Enrollment::factory()->create();

    $this->actingAs($user)->put(route('enrollments.update', $enrollment), [
        'student_id' => $enrollment->student_id,
        'school_class_id' => $enrollment->school_class_id,
        'enrollment_date' => $enrollment->enrollment_date->format('Y-m-d'),
        'status' => EnrollmentStatus::Active->value,
        'payment_method' => 'pix',
    ])->assertRedirect();

    expect(EnrollmentStatusHistory::count())->toBe(0)
        ->and($enrollment->fresh()->payment_method)->toBe('pix');
});

test('the bulk status change records one history row per enrollment', function () {
    $user = userWithRole('Operacional');
    $schoolClass = SchoolClass::factory()->create();
    $enrollments = Enrollment::factory()->count(3)->create(['school_class_id' => $schoolClass->id]);

    $this->actingAs($user)->post(route('enrollments.update-status-bulk', $schoolClass), [
        'enrollment_ids' => $enrollments->pluck('id')->all(),
        'status' => EnrollmentStatus::Graduating->value,
        'status_effective_date' => '2027-12-15',
        'status_reason' => 'Concluíram o curso',
    ])->assertRedirect();

    $changes = EnrollmentStatusHistory::whereNotNull('from_status')->get();
    expect($changes)->toHaveCount(3)
        ->and($changes->pluck('to_status')->unique()->all())->toBe([EnrollmentStatus::Graduating])
        ->and($changes->pluck('effective_date')->map->toDateString()->unique()->all())->toBe(['2027-12-15']);
});

test('the backfill previews by default and only writes with --force', function () {
    $course = Course::factory()->create([
        'billing_modality_id' => BillingModality::factory()->monthly(),
        'total_value' => 1200,
        'certification_percentage' => 10,
    ]);
    $schoolClass = SchoolClass::factory()->withDuration(12)->create(['course_id' => $course->id]);
    $enrollments = Enrollment::factory()->count(2)->create(['school_class_id' => $schoolClass->id, 'enrollment_date' => '2026-01-05']);

    // Cobrança mensal antiga por turma: base = 1200 × 2 ÷ 12 = 200; cobrado = 20.
    $legacyMonthly = Charge::factory()->monthly()->create([
        'partner_id' => $course->partner_id,
        'course_id' => $course->id,
        'school_class_id' => $schoolClass->id,
        'reference_month' => '2026-02-01',
        'base_value' => 200,
        'charged_value' => 20,
    ]);
    $single = Charge::factory()->create(['enrollment_id' => $enrollments[0]->id, 'charged_value' => 99.99, 'type' => ChargeType::Single]);

    $this->artisan('billing:backfill-phase1')->assertSuccessful();
    expect(EnrollmentStatusHistory::count())->toBe(0)
        ->and(DB::table('charge_enrollment')->count())->toBe(0);

    $this->artisan('billing:backfill-phase1', ['--force' => true])->assertSuccessful();

    expect(EnrollmentStatusHistory::count())->toBe(2)
        ->and(DB::table('charge_enrollment')->where('charge_id', $legacyMonthly->id)->sum('amount'))->toEqual('20.0000')
        ->and(DB::table('charge_enrollment')->where('charge_id', $single->id)->value('amount'))->toEqual('99.9900');

    // Rodar de novo não duplica nada.
    $this->artisan('billing:backfill-phase1', ['--force' => true])->assertSuccessful();
    expect(EnrollmentStatusHistory::count())->toBe(2)
        ->and(DB::table('charge_enrollment')->count())->toBe(3);
});
