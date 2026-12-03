<?php

use App\Enums\ChargeAsaasStatus;
use App\Models\Charge;

beforeEach(function () {
    config(['services.asaas.webhook_token' => 'test-webhook-token']);
});

test('a webhook without a valid token is rejected', function () {
    $charge = Charge::factory()->create(['asaas_charge_id' => 'pay_123']);

    $this->postJson(route('webhooks.asaas'), [
        'event' => 'PAYMENT_RECEIVED',
        'payment' => ['id' => 'pay_123', 'status' => 'RECEIVED'],
    ], ['asaas-access-token' => 'wrong-token'])
        ->assertUnauthorized();

    expect($charge->fresh()->asaas_status)->toBe(ChargeAsaasStatus::Pending);
});

test('a webhook without any token is rejected', function () {
    $this->postJson(route('webhooks.asaas'), [
        'event' => 'PAYMENT_RECEIVED',
        'payment' => ['id' => 'pay_123', 'status' => 'RECEIVED'],
    ])->assertUnauthorized();
});

test('a valid webhook updates the matching charge status', function () {
    $charge = Charge::factory()->create(['asaas_charge_id' => 'pay_123']);

    $this->postJson(route('webhooks.asaas'), [
        'event' => 'PAYMENT_RECEIVED',
        'payment' => ['id' => 'pay_123', 'status' => 'RECEIVED'],
    ], ['asaas-access-token' => 'test-webhook-token'])
        ->assertOk();

    expect($charge->fresh()->asaas_status)->toBe(ChargeAsaasStatus::Paid);
});

test('a valid webhook for an overdue payment updates the charge', function () {
    $charge = Charge::factory()->create(['asaas_charge_id' => 'pay_456']);

    $this->postJson(route('webhooks.asaas'), [
        'event' => 'PAYMENT_OVERDUE',
        'payment' => ['id' => 'pay_456', 'status' => 'OVERDUE'],
    ], ['asaas-access-token' => 'test-webhook-token'])
        ->assertOk();

    expect($charge->fresh()->asaas_status)->toBe(ChargeAsaasStatus::Overdue);
});

test('a valid webhook for an unknown payment id is acknowledged without error', function () {
    $this->postJson(route('webhooks.asaas'), [
        'event' => 'PAYMENT_RECEIVED',
        'payment' => ['id' => 'pay_does_not_exist', 'status' => 'RECEIVED'],
    ], ['asaas-access-token' => 'test-webhook-token'])
        ->assertOk();
});
