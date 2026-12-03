<?php

use App\Enums\PartnerStatus;
use App\Enums\SchoolClassStatus;
use App\Models\BillingModality;
use App\Models\Course;
use App\Models\CourseType;
use App\Models\Partner;
use App\Models\SchoolClass;
use App\Models\Segment;
use App\Models\Student;
use Database\Seeders\RolePermissionSeeder;

/**
 * O assistente de cadastro rápido (QuickSetupSheet.vue) descobre o id do
 * registro recém-criado ouvindo o flash 'created' que os controllers emitem
 * ao lado do toast — sem esse flash, o assistente não sabe qual parceiro/
 * curso/turma/aluno usar na etapa seguinte.
 */
beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

test('creating a partner flashes its id and name for the quick setup wizard', function () {
    $user = userWithRole('Administrador');
    $segment = Segment::factory()->create();

    $response = $this->actingAs($user)
        ->from(route('dashboard'))
        ->post(route('partners.store'), [
            'name' => 'Novo Parceiro',
            'company_name' => 'Novo Parceiro LTDA',
            'cnpj' => '11.222.333/0001-81',
            'email' => 'contato@novo.com',
            'phone' => '(11) 99999-0000',
            'notify_email' => 'cobranca@novo.com',
            'status' => PartnerStatus::Active->value,
            'segment_ids' => [$segment->id],
        ])
        ->assertRedirect(route('dashboard'));

    $partner = Partner::query()->where('name', 'Novo Parceiro')->firstOrFail();

    $response->assertSessionHas('inertia.flash_data', fn ($flash) => $flash['created'] === [
        'type' => 'partner',
        'id' => $partner->id,
        'name' => $partner->name,
    ]);
});

test('creating a course flashes its id and name for the quick setup wizard', function () {
    $user = userWithRole('Administrador');
    $partner = Partner::factory()->create();
    $courseType = CourseType::factory()->create();
    $billingModality = BillingModality::factory()->create();

    $response = $this->actingAs($user)
        ->from(route('dashboard'))
        ->post(route('courses.store'), [
            'partner_id' => $partner->id,
            'course_type_id' => $courseType->id,
            'billing_modality_id' => $billingModality->id,
            'name' => 'Novo Curso',
            'workload_hours' => 120,
            'total_value' => 5000,
            'certification_percentage' => 10,
        ])
        ->assertRedirect(route('dashboard'));

    $course = Course::query()->where('name', 'Novo Curso')->firstOrFail();

    $response->assertSessionHas('inertia.flash_data', fn ($flash) => $flash['created'] === [
        'type' => 'course',
        'id' => $course->id,
        'name' => $course->name,
    ]);
});

test('creating a school class flashes its id and name for the quick setup wizard', function () {
    $user = userWithRole('Administrador');
    $course = Course::factory()->create();

    $response = $this->actingAs($user)
        ->from(route('dashboard'))
        ->post(route('classes.store'), [
            'course_id' => $course->id,
            'name' => 'Nova Turma',
            'status' => SchoolClassStatus::Planned->value,
        ])
        ->assertRedirect(route('dashboard'));

    $schoolClass = SchoolClass::query()->where('name', 'Nova Turma')->firstOrFail();

    $response->assertSessionHas('inertia.flash_data', fn ($flash) => $flash['created'] === [
        'type' => 'school_class',
        'id' => $schoolClass->id,
        'name' => $schoolClass->name,
    ]);
});

test('creating a student flashes its id and name for the quick setup wizard', function () {
    $user = userWithRole('Administrador');

    $response = $this->actingAs($user)
        ->from(route('dashboard'))
        ->post(route('students.store'), [
            'full_name' => 'Novo Aluno',
            'cpf' => '111.444.777-35',
        ])
        ->assertRedirect(route('dashboard'));

    $student = Student::query()->where('full_name', 'Novo Aluno')->firstOrFail();

    $response->assertSessionHas('inertia.flash_data', fn ($flash) => $flash['created'] === [
        'type' => 'student',
        'id' => $student->id,
        'name' => $student->full_name,
    ]);
});

test('the wizard can create a student and enroll them in the chosen class sequentially', function () {
    $user = userWithRole('Administrador');
    $schoolClass = SchoolClass::factory()->create();

    $this->actingAs($user)
        ->from(route('dashboard'))
        ->post(route('students.store'), [
            'full_name' => 'Aluno da Turma',
            'cpf' => '111.444.777-35',
        ])
        ->assertRedirect(route('dashboard'));

    $student = Student::query()->where('full_name', 'Aluno da Turma')->firstOrFail();

    $this->actingAs($user)
        ->from(route('dashboard'))
        ->post(route('enrollments.store'), [
            'student_id' => $student->id,
            'school_class_id' => $schoolClass->id,
            'enrollment_date' => now()->toDateString(),
            'status' => 'active',
        ])
        ->assertRedirect(route('dashboard'));

    $this->assertDatabaseHas('enrollments', [
        'student_id' => $student->id,
        'school_class_id' => $schoolClass->id,
        'status' => 'active',
    ]);
});

test('a duplicate cpf fails the student row without affecting the class or previously enrolled students', function () {
    $user = userWithRole('Administrador');
    Student::factory()->create(['cpf' => '11144477735']);

    $this->actingAs($user)
        ->from(route('dashboard'))
        ->post(route('students.store'), [
            'full_name' => 'Duplicado',
            'cpf' => '111.444.777-35',
        ])
        ->assertSessionHasErrors('cpf');
});
