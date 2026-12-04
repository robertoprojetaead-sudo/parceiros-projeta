<?php

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config([
        'services.asaas.base_url' => 'https://api-sandbox.asaas.com/v3',
        'services.asaas.api_key' => '$aact_hmlg_000MzkwODA2MWY2OGM3MWRlMDU2NWM3MzJlNzZmNGZhZGY6OjAwMDAwMDAwMDAwMDAwMDAwMDA6OiRhYWNoXzAwMDA=',
    ]);
});

it('mostra URL base, prefixo e tamanho da chave e o status HTTP sem imprimir a chave inteira', function () {
    Http::fake(['*/finance/balance' => Http::response(['balance' => 0], 200)]);

    $apiKey = config('services.asaas.api_key');

    $this->artisan('asaas:check')
        ->expectsOutputToContain('https://api-sandbox.asaas.com/v3')
        ->expectsOutputToContain('$aact_hmlg_0')
        ->expectsOutputToContain(mb_strlen($apiKey).' caracteres')
        ->expectsOutputToContain('200')
        ->expectsOutputToContain('Conexão com o Asaas OK')
        ->doesntExpectOutputToContain($apiKey)
        ->doesntExpectOutputToContain(mb_substr($apiKey, 0, 13))
        ->assertSuccessful();

    Http::assertSent(fn (ClientRequest $request) => $request->method() === 'GET'
        && $request->url() === 'https://api-sandbox.asaas.com/v3/finance/balance'
        && $request->header('access_token') === [$apiKey]);
});

it('falha com a mensagem de chave inválida quando o Asaas responde 401', function () {
    Http::fake(['*' => Http::response('', 401)]);

    $this->artisan('asaas:check')
        ->expectsOutputToContain('401')
        ->expectsOutputToContain('Chave de API do Asaas inválida')
        ->assertFailed();
});

it('avisa quando a chave de produção é usada com a URL do sandbox', function () {
    config(['services.asaas.api_key' => '$aact_prod_abcdefghijklmnop']);
    Http::fake(['*' => Http::response('', 401)]);

    $this->artisan('asaas:check')
        ->expectsOutputToContain('a chave parece ser de produção')
        ->assertFailed();
});

it('falha sem chamar o Asaas quando a chave não está configurada', function () {
    config(['services.asaas.api_key' => null]);
    Http::fake();

    $this->artisan('asaas:check')
        ->expectsOutputToContain('(vazia)')
        ->expectsOutputToContain('0 caracteres')
        ->assertFailed();

    Http::assertNothingSent();
});

it('informa falha de conexão', function () {
    Http::fake(fn () => throw new ConnectionException('cURL error 6: Could not resolve host'));

    $this->artisan('asaas:check')
        ->expectsOutputToContain('Falha de conexão com o Asaas')
        ->assertFailed();
});
