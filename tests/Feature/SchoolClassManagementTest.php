<?php

use App\Enums\EnrollmentStatus;
use App\Enums\SchoolClassStatus;
use App\Models\Certificate;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\SchoolClass;
use Database\Seeders\RolePermissionSeeder;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

test('guests are redirected to the login page', function () {
    $this->get(route('classes.index'))->assertRedirect(route('login'));
});

test('operacional can list, search and create school classes', function () {
    $user = userWithRole('Operacional');
    SchoolClass::factory()->create(['name' => 'Turma Manhã']);
    SchoolClass::factory()->create(['name' => 'Turma Noite']);

    $this->actingAs($user)
        ->get(route('classes.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('school-classes/Index')
            ->has('schoolClasses.data', 2));

    $this->actingAs($user)
        ->get(route('classes.index', ['q' => 'Manhã']))
        ->assertInertia(fn ($page) => $page->has('schoolClasses.data', 1));

    $course = Course::factory()->create();

    $payload = [
        'course_id' => $course->id,
        'name' => 'Nova Turma',
        'code' => 'NT-0001',
        'start_date' => '2026-02-01',
        'expected_end_date' => '2026-08-01',
        'status' => SchoolClassStatus::Planned->value,
    ];

    $this->actingAs($user)
        ->from(route('classes.index'))
        ->post(route('classes.store'), $payload)
        ->assertRedirect(route('classes.index'));

    $this->assertDatabaseHas('school_classes', [
        'name' => 'Nova Turma',
        'course_id' => $course->id,
    ]);
});

test('operacional can set the duration in months of a school class', function () {
    $user = userWithRole('Operacional');
    $course = Course::factory()->create();

    $this->actingAs($user)
        ->post(route('classes.store'), [
            'course_id' => $course->id,
            'name' => 'Turma com duração',
            'status' => SchoolClassStatus::Planned->value,
            'duration_months' => 18,
        ])
        ->assertRedirect();

    $this->assertDatabaseHas('school_classes', [
        'name' => 'Turma com duração',
        'duration_months' => 18,
    ]);
});

test('duration_months must be a positive integer', function () {
    $user = userWithRole('Operacional');
    $course = Course::factory()->create();

    $this->actingAs($user)
        ->post(route('classes.store'), [
            'course_id' => $course->id,
            'name' => 'Turma inválida',
            'status' => SchoolClassStatus::Planned->value,
            'duration_months' => 0,
        ])
        ->assertSessionHasErrors('duration_months');
});

test('school classes can be filtered by course', function () {
    $user = userWithRole('Operacional');
    $courseA = Course::factory()->create();
    $courseB = Course::factory()->create();
    SchoolClass::factory()->create(['course_id' => $courseA->id]);
    SchoolClass::factory()->create(['course_id' => $courseB->id]);

    $this->actingAs($user)
        ->get(route('classes.index', ['course_id' => $courseA->id]))
        ->assertInertia(fn ($page) => $page->has('schoolClasses.data', 1));
});

test('the school class listing flags ready-to-complete classes', function () {
    $user = userWithRole('Operacional');

    $ready = SchoolClass::factory()->inProgress()->create(['start_date' => '2026-01-01']);
    $readyEnrollment = Enrollment::factory()->graduating()->create(['school_class_id' => $ready->id]);
    Certificate::factory()->issued()->create(['enrollment_id' => $readyEnrollment->id]);

    $notReady = SchoolClass::factory()->inProgress()->create(['start_date' => '2026-01-02']);
    Enrollment::factory()->graduating()->create(['school_class_id' => $notReady->id]);

    $response = $this->actingAs($user)->get(route('classes.index'));

    $data = collect($response->inertiaProps('schoolClasses.data'))->keyBy('id');

    expect($data[$ready->id]['ready_to_complete'])->toBeTrue();
    expect($data[$notReady->id]['ready_to_complete'])->toBeFalse();
});

test('expected end date must not be before the start date', function () {
    $user = userWithRole('Operacional');
    $course = Course::factory()->create();

    $this->actingAs($user)
        ->post(route('classes.store'), [
            'course_id' => $course->id,
            'name' => 'Turma Inválida',
            'start_date' => '2026-08-01',
            'expected_end_date' => '2026-01-01',
            'status' => SchoolClassStatus::Planned->value,
        ])
        ->assertSessionHasErrors('expected_end_date');
});

test('operacional can update a school class', function () {
    $user = userWithRole('Operacional');
    $schoolClass = SchoolClass::factory()->create(['name' => 'Nome antigo']);

    $this->actingAs($user)
        ->from(route('classes.index'))
        ->put(route('classes.update', $schoolClass), [
            'course_id' => $schoolClass->course_id,
            'name' => 'Nome novo',
            'status' => SchoolClassStatus::InProgress->value,
        ])
        ->assertRedirect(route('classes.index'));

    expect($schoolClass->fresh()->name)->toBe('Nome novo');
});

test('updating a school class returns to the page it was submitted from', function () {
    $user = userWithRole('Operacional');
    $schoolClass = SchoolClass::factory()->create();

    $this->actingAs($user)
        ->from(route('dashboard'))
        ->put(route('classes.update', $schoolClass), [
            'course_id' => $schoolClass->course_id,
            'name' => 'Nome novo',
            'status' => SchoolClassStatus::InProgress->value,
        ])
        ->assertRedirect(route('dashboard'));
});

test('operacional can delete a school class without enrollments', function () {
    $user = userWithRole('Operacional');
    $schoolClass = SchoolClass::factory()->create();

    $this->actingAs($user)
        ->delete(route('classes.destroy', $schoolClass))
        ->assertRedirect(route('classes.index'));

    $this->assertDatabaseMissing('school_classes', ['id' => $schoolClass->id]);
});

test('a school class with enrollments cannot be deleted', function () {
    $user = userWithRole('Operacional');
    $schoolClass = SchoolClass::factory()->create();
    Enrollment::factory()->create(['school_class_id' => $schoolClass->id]);

    $this->actingAs($user)
        ->delete(route('classes.destroy', $schoolClass))
        ->assertRedirect();

    $this->assertDatabaseHas('school_classes', ['id' => $schoolClass->id]);
});

test('operacional can complete a school class once every relevant enrollment has an issued certificate', function () {
    $user = userWithRole('Operacional');
    $schoolClass = SchoolClass::factory()->inProgress()->create();
    $enrollment = Enrollment::factory()->graduating()->create(['school_class_id' => $schoolClass->id]);
    Certificate::factory()->issued()->create(['enrollment_id' => $enrollment->id]);

    $this->actingAs($user)
        ->post(route('classes.complete', $schoolClass))
        ->assertRedirect();

    expect($schoolClass->fresh()->status)->toBe(SchoolClassStatus::Completed);
});

test('a school class cannot be completed while an enrollment has no issued certificate', function () {
    $user = userWithRole('Operacional');
    $schoolClass = SchoolClass::factory()->inProgress()->create();
    Enrollment::factory()->graduating()->create(['school_class_id' => $schoolClass->id]);

    $this->actingAs($user)
        ->post(route('classes.complete', $schoolClass))
        ->assertRedirect();

    expect($schoolClass->fresh()->status)->toBe(SchoolClassStatus::InProgress);
});

test('dropped out and on hold enrollments do not block completing a school class', function () {
    $user = userWithRole('Operacional');
    $schoolClass = SchoolClass::factory()->inProgress()->create();
    $graduating = Enrollment::factory()->graduating()->create(['school_class_id' => $schoolClass->id]);
    Certificate::factory()->issued()->create(['enrollment_id' => $graduating->id]);
    Enrollment::factory()->droppedOut()->create(['school_class_id' => $schoolClass->id]);
    Enrollment::factory()->create(['school_class_id' => $schoolClass->id, 'status' => EnrollmentStatus::OnHold]);

    $this->actingAs($user)
        ->post(route('classes.complete', $schoolClass))
        ->assertRedirect();

    expect($schoolClass->fresh()->status)->toBe(SchoolClassStatus::Completed);
});

test('a school class with no relevant enrollments cannot be completed', function () {
    $user = userWithRole('Operacional');
    $schoolClass = SchoolClass::factory()->inProgress()->create();
    Enrollment::factory()->droppedOut()->create(['school_class_id' => $schoolClass->id]);

    $this->actingAs($user)
        ->post(route('classes.complete', $schoolClass))
        ->assertRedirect();

    expect($schoolClass->fresh()->status)->toBe(SchoolClassStatus::InProgress);
});

test('financeiro cannot complete a school class', function () {
    $user = userWithRole('Financeiro');
    $schoolClass = SchoolClass::factory()->inProgress()->create();

    $this->actingAs($user)
        ->post(route('classes.complete', $schoolClass))
        ->assertForbidden();
});

test('financeiro can view school classes but cannot create, update or delete', function () {
    $user = userWithRole('Financeiro');
    $schoolClass = SchoolClass::factory()->create();

    $this->actingAs($user)->get(route('classes.index'))->assertOk();
    $this->actingAs($user)->post(route('classes.store'), [])->assertForbidden();
    $this->actingAs($user)->put(route('classes.update', $schoolClass), [])->assertForbidden();
    $this->actingAs($user)->delete(route('classes.destroy', $schoolClass))->assertForbidden();
});
