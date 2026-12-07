<?php

use App\Exceptions\AsaasApiException;
use App\Models\Partner;
use App\Services\Asaas\AsaasClient;
use Illuminate\Support\Facades\Http;

function createAsaasCustomerFailing(int $status, mixed $body): string
{
    Http::fake(['*/customers' => Http::response($body, $status)]);

    try {
        app(AsaasClient::class)->createCustomer(Partner::factory()->create());
    } catch (AsaasApiException $exception) {
        return $exception->getMessage();
    }

    throw new RuntimeException('Esperava AsaasApiException.');
}

it('mostra chave de API inválida quando o Asaas responde 401', function () {
    expect(createAsaasCustomerFailing(401, ''))
        ->toStartWith('Chave de API do Asaas inválida.')
        ->not->toContain('Não foi possível cadastrar o parceiro');
});

it('mostra o motivo devolvido pelo Asaas quando a resposta é 400', function () {
    $message = createAsaasCustomerFailing(400, ['errors' => [
        ['code' => 'invalid_cpfCnpj', 'description' => 'O CPF/CNPJ informado é inválido.'],
        ['code' => 'invalid_email', 'description' => 'O e-mail informado é inválido.'],
    ]]);

    expect($message)->toBe('Não foi possível cadastrar o parceiro no Asaas. Motivo informado pelo Asaas: O CPF/CNPJ informado é inválido. O e-mail informado é inválido.');
});

it('avisa quando o 400 vem sem motivo', function () {
    expect(createAsaasCustomerFailing(400, []))
        ->toBe('Não foi possível cadastrar o parceiro no Asaas. O Asaas recusou os dados enviados, sem informar o motivo.');
});

it('mantém a mensagem genérica com o status HTTP nos demais erros', function () {
    expect(createAsaasCustomerFailing(500, ['errors' => [['description' => 'Erro interno']]]))
        ->toBe('Não foi possível cadastrar o parceiro no Asaas. (HTTP 500)');
});
