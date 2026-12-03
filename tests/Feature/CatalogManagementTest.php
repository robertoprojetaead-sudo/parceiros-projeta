<?php

use App\Models\BillingModality;
use App\Models\Course;
use App\Models\CourseType;
use App\Models\Partner;
use App\Models\Segment;
use Database\Seeders\RolePermissionSeeder;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

test('guests are redirected to the login page', function () {
    $this->get(route('catalogs.index'))->assertRedirect(route('login'));
});

test('administrador can view, create, update and delete a course type', function () {
    $user = userWithRole('Administrador');

    $this->actingAs($user)
        ->get(route('catalogs.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('catalogs/Index'));

    $this->actingAs($user)
        ->post(route('course-types.store'), ['name' => 'Curso livre'])
        ->assertRedirect();

    $courseType = CourseType::firstWhere('name', 'Curso livre');
    expect($courseType)->not->toBeNull();

    $this->actingAs($user)
        ->put(route('course-types.update', $courseType), ['name' => 'Curso livre atualizado'])
        ->assertRedirect();

    expect($courseType->fresh()->name)->toBe('Curso livre atualizado');

    $this->actingAs($user)
        ->delete(route('course-types.destroy', $courseType))
        ->assertRedirect();

    $this->assertDatabaseMissing('course_types', ['id' => $courseType->id]);
});

test('a course type in use cannot be deleted', function () {
    $user = userWithRole('Administrador');
    $courseType = CourseType::factory()->create();
    Course::factory()->create(['course_type_id' => $courseType->id]);

    $this->actingAs($user)
        ->delete(route('course-types.destroy', $courseType))
        ->assertRedirect();

    $this->assertDatabaseHas('course_types', ['id' => $courseType->id]);
});

test('administrador can create and delete a billing modality', function () {
    $user = userWithRole('Administrador');

    $this->actingAs($user)
        ->post(route('billing-modalities.store'), ['name' => 'Mensal', 'charge_type' => 'monthly'])
        ->assertRedirect();

    $billingModality = BillingModality::firstWhere('name', 'Mensal');
    expect($billingModality)->not->toBeNull();

    $this->actingAs($user)
        ->delete(route('billing-modalities.destroy', $billingModality))
        ->assertRedirect();

    $this->assertDatabaseMissing('billing_modalities', ['id' => $billingModality->id]);
});

test('operacional can view catalogs but cannot manage them', function () {
    $user = userWithRole('Operacional');

    $this->actingAs($user)->get(route('catalogs.index'))->assertOk();
    $this->actingAs($user)->post(route('course-types.store'), ['name' => 'Curso livre'])->assertForbidden();
    $this->actingAs($user)->post(route('billing-modalities.store'), ['name' => 'Mensal'])->assertForbidden();
    $this->actingAs($user)->post(route('segments.store'), ['name' => 'Odonto'])->assertForbidden();
});

test('administrador can view, create, update and delete a segment', function () {
    $user = userWithRole('Administrador');

    $this->actingAs($user)
        ->get(route('catalogs.index'))
        ->assertInertia(fn ($page) => $page->has('segments'));

    $this->actingAs($user)
        ->post(route('segments.store'), ['name' => 'Odonto'])
        ->assertRedirect();

    $segment = Segment::firstWhere('name', 'Odonto');
    expect($segment)->not->toBeNull();

    $this->actingAs($user)
        ->put(route('segments.update', $segment), ['name' => 'Odontologia'])
        ->assertRedirect();

    expect($segment->fresh()->name)->toBe('Odontologia');

    $this->actingAs($user)
        ->delete(route('segments.destroy', $segment))
        ->assertRedirect();

    $this->assertDatabaseMissing('segments', ['id' => $segment->id]);
});

test('a segment in use by a partner cannot be deleted', function () {
    $user = userWithRole('Administrador');
    $segment = Segment::factory()->create();
    $partner = Partner::factory()->create();
    $partner->segments()->attach($segment);

    $this->actingAs($user)
        ->delete(route('segments.destroy', $segment))
        ->assertRedirect();

    $this->assertDatabaseHas('segments', ['id' => $segment->id]);
});

test('segment name must be unique', function () {
    $user = userWithRole('Administrador');
    Segment::factory()->create(['name' => 'Odonto']);

    $this->actingAs($user)
        ->post(route('segments.store'), ['name' => 'Odonto'])
        ->assertSessionHasErrors('name');
});
