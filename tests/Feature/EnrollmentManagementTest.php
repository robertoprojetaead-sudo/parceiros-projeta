<?php

use App\Enums\EnrollmentStatus;
use App\Models\Certificate;
use App\Models\Enrollment;
use App\Models\SchoolClass;
use App\Models\Student;
use Database\Seeders\RolePermissionSeeder;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

test('guests are redirected to the login page', function () {
    $this->post(route('enrollments.store'), [])->assertRedirect(route('login'));
});

test('operacional can enroll a student in a school class', function () {
    $user = userWithRole('Operacional');
    $student = Student::factory()->create();
    $schoolClass = SchoolClass::factory()->create();

    $this->actingAs($user)
        ->post(route('enrollments.store'), [
            'student_id' => $student->id,
            'school_class_id' => $schoolClass->id,
            'enrollment_date' => '2026-02-01',
            'payment_method' => 'boleto',
            'status' => EnrollmentStatus::Active->value,
        ])
        ->assertRedirect();

    $this->assertDatabaseHas('enrollments', [
        'student_id' => $student->id,
        'school_class_id' => $schoolClass->id,
    ]);
});

test('a student cannot be enrolled twice in the same school class', function () {
    $user = userWithRole('Operacional');
    $student = Student::factory()->create();
    $schoolClass = SchoolClass::factory()->create();
    Enrollment::factory()->create([
        'student_id' => $student->id,
        'school_class_id' => $schoolClass->id,
    ]);

    $this->actingAs($user)
        ->post(route('enrollments.store'), [
            'student_id' => $student->id,
            'school_class_id' => $schoolClass->id,
            'enrollment_date' => '2026-02-01',
            'status' => EnrollmentStatus::Active->value,
        ])
        ->assertSessionHasErrors('school_class_id');
});

test('operacional can update an enrollment status', function () {
    $user = userWithRole('Operacional');
    $enrollment = Enrollment::factory()->create();

    $this->actingAs($user)
        ->put(route('enrollments.update', $enrollment), [
            'student_id' => $enrollment->student_id,
            'school_class_id' => $enrollment->school_class_id,
            'enrollment_date' => $enrollment->enrollment_date->format('Y-m-d'),
            'status' => EnrollmentStatus::Graduating->value,
        ])
        ->assertRedirect();

    expect($enrollment->fresh()->status)->toBe(EnrollmentStatus::Graduating);
});

test('operacional can delete an enrollment without monthly fees or certificate', function () {
    $user = userWithRole('Operacional');
    $enrollment = Enrollment::factory()->create();

    $this->actingAs($user)
        ->delete(route('enrollments.destroy', $enrollment))
        ->assertRedirect();

    $this->assertDatabaseMissing('enrollments', ['id' => $enrollment->id]);
});

test('an enrollment with a certificate cannot be deleted', function () {
    $user = userWithRole('Operacional');
    $enrollment = Enrollment::factory()->create();
    Certificate::factory()->create(['enrollment_id' => $enrollment->id]);

    $this->actingAs($user)
        ->delete(route('enrollments.destroy', $enrollment))
        ->assertRedirect();

    $this->assertDatabaseHas('enrollments', ['id' => $enrollment->id]);
});

test('financeiro cannot manage enrollments', function () {
    $user = userWithRole('Financeiro');

    $this->actingAs($user)->post(route('enrollments.store'), [])->assertForbidden();
});
