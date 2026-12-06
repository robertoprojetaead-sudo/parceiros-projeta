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

it('explica a chave de API recusada quando o Asaas responde 401 com corpo vazio', function () {
    expect(createAsaasCustomerFailing(401, ''))
        ->toBe('Não foi possível cadastrar o parceiro no Asaas. O Asaas recusou a chave de API (HTTP 401). Confira se ASAAS_API_KEY está correta e é do mesmo ambiente de ASAAS_BASE_URL (sandbox ou produção); no servidor, rode php artisan asaas:check.');
});

it('envia o header access_token e um User-Agent identificando a aplicação', function () {
    config(['services.asaas.api_key' => '$aact_hmlg_chave', 'services.asaas.user_agent' => 'CertFlow/1.0 (+https://exemplo.test)']);
    Http::fake(['*/customers' => Http::response(['id' => 'cus_1'], 200)]);

    app(AsaasClient::class)->createCustomer(Partner::factory()->create());

    Http::assertSent(fn ($request) => $request->header('access_token') === ['$aact_hmlg_chave']
        && $request->header('User-Agent') === ['CertFlow/1.0 (+https://exemplo.test)']);
});

it('mostra o motivo devolvido pelo Asaas quando a resposta é 400', function () {
    $message = createAsaasCustomerFailing(400, ['errors' => [
        ['code' => 'invalid_cpfCnpj', 'description' => 'O CPF/CNPJ informado é inválido.'],
        ['code' => 'invalid_email', 'description' => 'O e-mail informado é inválido.'],
    ]]);

    expect($message)->toBe('Não foi possível cadastrar o parceiro no Asaas. O Asaas recusou os dados enviados (HTTP 400): O CPF/CNPJ informado é inválido. O e-mail informado é inválido.');
});

it('avisa quando o 400 vem sem motivo', function () {
    expect(createAsaasCustomerFailing(400, []))
        ->toBe('Não foi possível cadastrar o parceiro no Asaas. O Asaas recusou os dados enviados (HTTP 400), sem informar o motivo.');
});

it('mantém a mensagem genérica com o status HTTP nos demais erros', function () {
    expect(createAsaasCustomerFailing(500, ['errors' => [['description' => 'Erro interno']]]))
        ->toBe('Não foi possível cadastrar o parceiro no Asaas. (HTTP 500)');
});
