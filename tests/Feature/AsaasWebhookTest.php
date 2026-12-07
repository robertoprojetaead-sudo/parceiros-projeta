<?php

use App\Enums\ChargeAsaasStatus;
use App\Models\Charge;
use Illuminate\Support\Facades\Log;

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

test('the header name is case-insensitive', function () {
    $charge = Charge::factory()->create(['asaas_charge_id' => 'pay_123']);

    $this->postJson(route('webhooks.asaas'), [
        'event' => 'PAYMENT_RECEIVED',
        'payment' => ['id' => 'pay_123', 'status' => 'RECEIVED'],
    ], ['Asaas-Access-Token' => 'test-webhook-token'])
        ->assertOk();

    expect($charge->fresh()->asaas_status)->toBe(ChargeAsaasStatus::Paid);
});

test('the configured token is accepted with surrounding whitespace, newline or quotes', function (string $configured) {
    config(['services.asaas.webhook_token' => $configured]);
    $charge = Charge::factory()->create(['asaas_charge_id' => 'pay_123']);

    $this->postJson(route('webhooks.asaas'), [
        'event' => 'PAYMENT_RECEIVED',
        'payment' => ['id' => 'pay_123', 'status' => 'RECEIVED'],
    ], ['asaas-access-token' => 'test-webhook-token'])
        ->assertOk();

    expect($charge->fresh()->asaas_status)->toBe(ChargeAsaasStatus::Paid);
})->with([
    'trailing newline' => "test-webhook-token\n",
    'windows line ending' => "test-webhook-token\r\n",
    'spaces' => '  test-webhook-token ',
    'double quotes' => '"test-webhook-token"',
    'single quotes' => "'test-webhook-token'",
]);

test('the received token is trimmed before comparing', function () {
    $this->postJson(route('webhooks.asaas'), [
        'event' => 'PAYMENT_RECEIVED',
        'payment' => ['id' => 'pay_does_not_exist', 'status' => 'RECEIVED'],
    ], ['asaas-access-token' => ' test-webhook-token '])
        ->assertOk();
});

test('a webhook is rejected when no token is configured, even with an empty header', function () {
    config(['services.asaas.webhook_token' => '  ']);

    $this->postJson(route('webhooks.asaas'), [
        'event' => 'PAYMENT_RECEIVED',
    ], ['asaas-access-token' => ''])
        ->assertUnauthorized();
});

test('a rejected webhook logs the token lengths without the token values', function () {
    Log::spy();

    $this->postJson(route('webhooks.asaas'), [
        'event' => 'PAYMENT_RECEIVED',
    ], ['asaas-access-token' => 'wrong'])
        ->assertUnauthorized();

    Log::shouldHaveReceived('warning')->once()->withArgs(function (string $message, array $context): bool {
        return $context === [
            'header_present' => true,
            'header_empty' => false,
            'received_token_length' => 5,
            'configured_token_length' => 18,
            'configured_token_empty' => false,
            'header_names' => $context['header_names'],
            'ip' => '127.0.0.1',
            'user_agent' => 'Symfony',
        ] && ! str_contains(json_encode($context), 'test-webhook-token')
            && ! str_contains(json_encode($context), 'wrong');
    });
});

test('a rejected webhook without the header logs that it was missing', function () {
    Log::spy();

    $this->postJson(route('webhooks.asaas'), ['event' => 'PAYMENT_RECEIVED'])
        ->assertUnauthorized();

    Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $message, array $context): bool => $context['header_present'] === false
        && $context['header_empty'] === true
        && $context['received_token_length'] === 0
        && $context['configured_token_length'] === 18);
});

test('a rejected webhook logs the request header names, origin ip and user agent, but no header values', function () {
    Log::spy();

    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])
        ->postJson(route('webhooks.asaas'), ['event' => 'PAYMENT_RECEIVED'], [
            'User-Agent' => 'Asaas-Webhook/1.0',
            'Authorization' => 'Bearer secret-bearer-value',
            'Cookie' => 'session=secret-cookie-value',
            'X-Signature' => 'secret-signature-value',
            'X-Forwarded-For' => '198.51.100.20',
        ])
        ->assertUnauthorized();

    Log::shouldHaveReceived('warning')->once()->withArgs(function (string $message, array $context): bool {
        $encoded = json_encode($context);

        return $context['header_present'] === false
            && $context['ip'] === '203.0.113.7'
            && $context['user_agent'] === 'Asaas-Webhook/1.0'
            && array_is_list($context['header_names'])
            && empty(array_diff(
                ['user-agent', 'authorization', 'cookie', 'x-signature', 'x-forwarded-for', 'content-type'],
                $context['header_names'],
            ))
            && ! str_contains($encoded, 'secret-bearer-value')
            && ! str_contains($encoded, 'secret-cookie-value')
            && ! str_contains($encoded, 'secret-signature-value')
            && ! str_contains($encoded, '198.51.100.20');
    });
});
