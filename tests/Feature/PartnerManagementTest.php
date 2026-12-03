<?php

use App\Enums\PartnerStatus;
use App\Models\Course;
use App\Models\Partner;
use App\Models\Segment;
use Database\Seeders\RolePermissionSeeder;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

test('guests are redirected to the login page', function () {
    $this->get(route('partners.index'))->assertRedirect(route('login'));
});

test('administrador can list, search and create partners', function () {
    $user = userWithRole('Administrador');
    $segment = Segment::factory()->create();
    Partner::factory()->create(['name' => 'Faculdade Facop']);
    Partner::factory()->create(['name' => 'Instituto Alfa']);

    $this->actingAs($user)
        ->get(route('partners.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('partners/Index')
            ->has('partners.data', 2));

    $this->actingAs($user)
        ->get(route('partners.index', ['q' => 'Facop']))
        ->assertInertia(fn ($page) => $page->has('partners.data', 1));

    $payload = [
        'name' => 'Nova Instituição',
        'company_name' => 'Nova Instituição LTDA',
        'cnpj' => '11.222.333/0001-81',
        'email' => 'contato@nova.com',
        'phone' => '(11) 99999-0000',
        'notify_email' => 'cobranca@nova.com',
        'status' => PartnerStatus::Active->value,
        'segment_ids' => [$segment->id],
    ];

    $this->actingAs($user)
        ->from(route('partners.index'))
        ->post(route('partners.store'), $payload)
        ->assertRedirect(route('partners.index'));

    $this->assertDatabaseHas('partners', [
        'name' => 'Nova Instituição',
        'cnpj' => '11222333000181',
    ]);
});

test('cnpj must be unique regardless of formatting', function () {
    $user = userWithRole('Administrador');
    Partner::factory()->create(['cnpj' => '11222333000181']);

    $this->actingAs($user)
        ->post(route('partners.store'), [
            'name' => 'Duplicada',
            'company_name' => 'Duplicada LTDA',
            'cnpj' => '11.222.333/0001-81',
            'email' => 'contato@duplicada.com',
            'status' => PartnerStatus::Active->value,
        ])
        ->assertSessionHasErrors('cnpj');
});

test('administrador can update a partner', function () {
    $user = userWithRole('Administrador');
    $partner = Partner::factory()->create(['name' => 'Nome antigo']);
    $segment = Segment::factory()->create();

    $this->actingAs($user)
        ->from(route('partners.index'))
        ->put(route('partners.update', $partner), [
            'name' => 'Nome novo',
            'company_name' => $partner->company_name,
            'cnpj' => $partner->cnpj,
            'email' => $partner->email,
            'phone' => $partner->phone,
            'notify_email' => $partner->notify_email,
            'status' => PartnerStatus::Active->value,
            'segment_ids' => [$segment->id],
        ])
        ->assertRedirect(route('partners.index'));

    expect($partner->fresh()->name)->toBe('Nome novo');
});

test('updating a partner returns to the page it was submitted from', function () {
    $user = userWithRole('Administrador');
    $partner = Partner::factory()->create();
    $segment = Segment::factory()->create();

    $this->actingAs($user)
        ->from(route('dashboard'))
        ->put(route('partners.update', $partner), [
            'name' => 'Nome novo',
            'company_name' => $partner->company_name,
            'cnpj' => $partner->cnpj,
            'email' => $partner->email,
            'phone' => $partner->phone,
            'notify_email' => $partner->notify_email,
            'status' => PartnerStatus::Active->value,
            'segment_ids' => [$segment->id],
        ])
        ->assertRedirect(route('dashboard'));
});

test('administrador can delete a partner without courses', function () {
    $user = userWithRole('Administrador');
    $partner = Partner::factory()->create();

    $this->actingAs($user)
        ->delete(route('partners.destroy', $partner))
        ->assertRedirect(route('partners.index'));

    $this->assertDatabaseMissing('partners', ['id' => $partner->id]);
});

test('a partner with courses cannot be deleted', function () {
    $user = userWithRole('Administrador');
    $partner = Partner::factory()->create();
    Course::factory()->create(['partner_id' => $partner->id]);

    $this->actingAs($user)
        ->delete(route('partners.destroy', $partner))
        ->assertRedirect();

    $this->assertDatabaseHas('partners', ['id' => $partner->id]);
});

test('consulta can view partners but cannot create, update or delete', function () {
    $user = userWithRole('Consulta');
    $partner = Partner::factory()->create();

    $this->actingAs($user)->get(route('partners.index'))->assertOk();
    $this->actingAs($user)->post(route('partners.store'), [])->assertForbidden();
    $this->actingAs($user)->put(route('partners.update', $partner), [])->assertForbidden();
    $this->actingAs($user)->delete(route('partners.destroy', $partner))->assertForbidden();
});

test('administrador can create a partner with multiple segments', function () {
    $user = userWithRole('Administrador');
    $odonto = Segment::factory()->create(['name' => 'Odonto']);
    $estetica = Segment::factory()->create(['name' => 'Estética']);

    $this->actingAs($user)
        ->post(route('partners.store'), [
            'name' => 'Parceiro XPTO',
            'company_name' => 'Parceiro XPTO LTDA',
            'cnpj' => '11.222.333/0001-81',
            'email' => 'contato@xpto.com',
            'phone' => '(11) 99999-0000',
            'notify_email' => 'cobranca@xpto.com',
            'status' => PartnerStatus::Active->value,
            'segment_ids' => [$odonto->id, $estetica->id],
        ])
        ->assertRedirect();

    $partner = Partner::firstWhere('name', 'Parceiro XPTO');
    expect($partner->segments()->pluck('segments.id')->sort()->values()->all())
        ->toBe([$odonto->id, $estetica->id]);
});

test('updating a partner replaces its segments', function () {
    $user = userWithRole('Administrador');
    $partner = Partner::factory()->create();
    $odonto = Segment::factory()->create();
    $estetica = Segment::factory()->create();
    $partner->segments()->attach($odonto);

    $this->actingAs($user)
        ->put(route('partners.update', $partner), [
            'name' => $partner->name,
            'company_name' => $partner->company_name,
            'cnpj' => $partner->cnpj,
            'email' => $partner->email,
            'phone' => $partner->phone,
            'notify_email' => $partner->notify_email,
            'status' => PartnerStatus::Active->value,
            'segment_ids' => [$estetica->id],
        ])
        ->assertRedirect();

    expect($partner->segments()->pluck('segments.id')->all())->toBe([$estetica->id]);
});

test('segment_ids must reference existing segments', function () {
    $user = userWithRole('Administrador');

    $this->actingAs($user)
        ->post(route('partners.store'), [
            'name' => 'Parceiro Inválido',
            'company_name' => 'Parceiro Inválido LTDA',
            'cnpj' => '22.333.444/0001-90',
            'email' => 'contato@invalido.com',
            'phone' => '(11) 99999-0000',
            'notify_email' => 'cobranca@invalido.com',
            'status' => PartnerStatus::Active->value,
            'segment_ids' => [99999],
        ])
        ->assertSessionHasErrors('segment_ids.0');
});

test('phone, notify_email and segment_ids are required', function () {
    $user = userWithRole('Administrador');

    $this->actingAs($user)
        ->post(route('partners.store'), [
            'name' => 'Parceiro Incompleto',
            'company_name' => 'Parceiro Incompleto LTDA',
            'cnpj' => '33.444.555/0001-01',
            'email' => 'contato@incompleto.com',
            'status' => PartnerStatus::Active->value,
        ])
        ->assertSessionHasErrors(['phone', 'notify_email', 'segment_ids']);
});
