<?php

use App\Models\BillingModality;
use App\Models\Course;
use App\Models\CourseType;
use App\Models\Partner;
use App\Models\SchoolClass;
use Database\Seeders\RolePermissionSeeder;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

test('guests are redirected to the login page', function () {
    $this->get(route('courses.index'))->assertRedirect(route('login'));
});

test('administrador can list, search and create courses', function () {
    $user = userWithRole('Administrador');
    Course::factory()->create(['name' => 'Curso de Gestão']);
    Course::factory()->create(['name' => 'Curso de Marketing']);

    $this->actingAs($user)
        ->get(route('courses.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('courses/Index')
            ->has('courses.data', 2));

    $this->actingAs($user)
        ->get(route('courses.index', ['q' => 'Gestão']))
        ->assertInertia(fn ($page) => $page->has('courses.data', 1));

    $partner = Partner::factory()->create();
    $courseType = CourseType::factory()->create();
    $billingModality = BillingModality::factory()->create();

    $payload = [
        'partner_id' => $partner->id,
        'course_type_id' => $courseType->id,
        'billing_modality_id' => $billingModality->id,
        'name' => 'Novo Curso',
        'workload_hours' => 120,
        'coordinator_name' => 'Fulano',
        'total_value' => 5000,
        'certification_percentage' => 10,
    ];

    $this->actingAs($user)
        ->from(route('courses.index'))
        ->post(route('courses.store'), $payload)
        ->assertRedirect(route('courses.index'));

    $this->assertDatabaseHas('courses', [
        'name' => 'Novo Curso',
        'partner_id' => $partner->id,
    ]);
});

test('courses can be filtered by partner', function () {
    $user = userWithRole('Administrador');
    $partnerA = Partner::factory()->create();
    $partnerB = Partner::factory()->create();
    Course::factory()->create(['partner_id' => $partnerA->id]);
    Course::factory()->create(['partner_id' => $partnerB->id]);

    $this->actingAs($user)
        ->get(route('courses.index', ['partner_id' => $partnerA->id]))
        ->assertInertia(fn ($page) => $page->has('courses.data', 1));
});

test('certification percentage must be between 0 and 100', function () {
    $user = userWithRole('Administrador');
    $partner = Partner::factory()->create();
    $courseType = CourseType::factory()->create();
    $billingModality = BillingModality::factory()->create();

    $this->actingAs($user)
        ->post(route('courses.store'), [
            'partner_id' => $partner->id,
            'course_type_id' => $courseType->id,
            'billing_modality_id' => $billingModality->id,
            'name' => 'Curso Inválido',
            'workload_hours' => 40,
            'total_value' => 100,
            'certification_percentage' => 150,
        ])
        ->assertSessionHasErrors('certification_percentage');
});

test('administrador can update a course', function () {
    $user = userWithRole('Administrador');
    $course = Course::factory()->create(['name' => 'Nome antigo']);

    $this->actingAs($user)
        ->put(route('courses.update', $course), [
            'partner_id' => $course->partner_id,
            'course_type_id' => $course->course_type_id,
            'billing_modality_id' => $course->billing_modality_id,
            'name' => 'Nome novo',
            'workload_hours' => $course->workload_hours,
            'total_value' => $course->total_value,
            'certification_percentage' => $course->certification_percentage,
        ])
        ->assertRedirect(route('courses.index'));

    expect($course->fresh()->name)->toBe('Nome novo');
});

test('administrador can delete a course without school classes', function () {
    $user = userWithRole('Administrador');
    $course = Course::factory()->create();

    $this->actingAs($user)
        ->delete(route('courses.destroy', $course))
        ->assertRedirect(route('courses.index'));

    $this->assertDatabaseMissing('courses', ['id' => $course->id]);
});

test('a course with school classes cannot be deleted', function () {
    $user = userWithRole('Administrador');
    $course = Course::factory()->create();
    SchoolClass::factory()->create(['course_id' => $course->id]);

    $this->actingAs($user)
        ->delete(route('courses.destroy', $course))
        ->assertRedirect();

    $this->assertDatabaseHas('courses', ['id' => $course->id]);
});

test('consulta can view courses but cannot create, update or delete', function () {
    $user = userWithRole('Consulta');
    $course = Course::factory()->create();

    $this->actingAs($user)->get(route('courses.index'))->assertOk();
    $this->actingAs($user)->post(route('courses.store'), [])->assertForbidden();
    $this->actingAs($user)->put(route('courses.update', $course), [])->assertForbidden();
    $this->actingAs($user)->delete(route('courses.destroy', $course))->assertForbidden();
});
