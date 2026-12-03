<?php

use App\Models\Enrollment;
use App\Models\Student;
use Database\Seeders\RolePermissionSeeder;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

test('guests are redirected to the login page', function () {
    $this->get(route('students.index'))->assertRedirect(route('login'));
});

test('operacional can list, search and create students', function () {
    $user = userWithRole('Operacional');
    Student::factory()->create(['full_name' => 'Maria da Silva']);
    Student::factory()->create(['full_name' => 'João Souza']);

    $this->actingAs($user)
        ->get(route('students.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('students/Index')
            ->has('students.data', 2));

    $this->actingAs($user)
        ->get(route('students.index', ['q' => 'Maria']))
        ->assertInertia(fn ($page) => $page->has('students.data', 1));

    $payload = [
        'full_name' => 'Novo Aluno',
        'cpf' => '111.444.777-35',
        'email' => 'aluno@email.com',
    ];

    $this->actingAs($user)
        ->from(route('students.index'))
        ->post(route('students.store'), $payload)
        ->assertRedirect(route('students.index'));

    $this->assertDatabaseHas('students', [
        'full_name' => 'Novo Aluno',
        'cpf_hash' => hash('sha256', '11144477735'),
    ]);
});

test('cpf must be unique regardless of formatting', function () {
    $user = userWithRole('Operacional');
    Student::factory()->create(['cpf' => '11144477735']);

    $this->actingAs($user)
        ->post(route('students.store'), [
            'full_name' => 'Duplicado',
            'cpf' => '111.444.777-35',
        ])
        ->assertSessionHasErrors('cpf');
});

test('operacional can update a student', function () {
    $user = userWithRole('Operacional');
    $student = Student::factory()->create(['full_name' => 'Nome antigo']);

    $this->actingAs($user)
        ->put(route('students.update', $student), [
            'full_name' => 'Nome novo',
            'cpf' => $student->cpf,
        ])
        ->assertRedirect(route('students.index'));

    expect($student->fresh()->full_name)->toBe('Nome novo');
});

test('operacional can delete a student without enrollments', function () {
    $user = userWithRole('Operacional');
    $student = Student::factory()->create();

    $this->actingAs($user)
        ->delete(route('students.destroy', $student))
        ->assertRedirect(route('students.index'));

    $this->assertDatabaseMissing('students', ['id' => $student->id]);
});

test('a student with enrollments cannot be deleted', function () {
    $user = userWithRole('Operacional');
    $student = Student::factory()->create();
    Enrollment::factory()->create(['student_id' => $student->id]);

    $this->actingAs($user)
        ->delete(route('students.destroy', $student))
        ->assertRedirect();

    $this->assertDatabaseHas('students', ['id' => $student->id]);
});

test('financeiro cannot view students', function () {
    $user = userWithRole('Financeiro');

    $this->actingAs($user)->get(route('students.index'))->assertForbidden();
});

test('consulta can view students but cannot create, update or delete', function () {
    $user = userWithRole('Consulta');
    $student = Student::factory()->create();

    $this->actingAs($user)->get(route('students.index'))->assertOk();
    $this->actingAs($user)->post(route('students.store'), [])->assertForbidden();
    $this->actingAs($user)->put(route('students.update', $student), [])->assertForbidden();
    $this->actingAs($user)->delete(route('students.destroy', $student))->assertForbidden();
});
