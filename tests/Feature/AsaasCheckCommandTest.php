<?php

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

const ASAAS_CHECK_SANDBOX_KEY = '$aact_hmlg_000MzkwODA2MWY2OGM3MWRlMDU2NWM3MzJlNzZmNGZhZGY6OjAwMDAwMDAwMDAwMDAwMDAwMDA6OiRhYWNoXzAwMDA=';

/**
 * Aponta o app para um .env temporário (o comando compara a config com o
 * que está no .env).
 *
 * @param  array<string, string>  $variables
 */
function useAsaasCheckDotenv(array $variables): void
{
    $directory = test()->dotenvDirectory;
    File::ensureDirectoryExists($directory);

    $lines = collect($variables)->map(fn (string $value, string $name) => "{$name}={$value}")->implode("\n");
    File::put($directory.'/.env', $lines."\n");

    app()->useEnvironmentPath($directory);
}

beforeEach(function () {
    $this->dotenvDirectory = sys_get_temp_dir().'/asaas-check-'.uniqid();

    config([
        'services.asaas.base_url' => 'https://api-sandbox.asaas.com/v3',
        'services.asaas.api_key' => ASAAS_CHECK_SANDBOX_KEY,
        'services.asaas.user_agent' => 'CertFlow/1.0 (+https://parceiros.exemplo.test)',
    ]);

    useAsaasCheckDotenv([
        'ASAAS_BASE_URL' => 'https://api-sandbox.asaas.com/v3',
        'ASAAS_API_KEY' => ASAAS_CHECK_SANDBOX_KEY,
    ]);
});

afterEach(function () {
    File::deleteDirectory($this->dotenvDirectory);
});

it('mostra e loga URL, prefixo e tamanho da chave, header, User-Agent, status e corpo sem expor a chave', function () {
    Log::spy();
    Http::fake(['*/finance/balance' => Http::response(['balance' => 1234.56], 200)]);

    $apiKey = ASAAS_CHECK_SANDBOX_KEY;

    $this->artisan('asaas:check')
        ->expectsOutputToContain('https://api-sandbox.asaas.com/v3')
        ->expectsOutputToContain('$aact_hmlg_0')
        ->expectsOutputToContain(mb_strlen($apiKey).' caracteres')
        ->expectsOutputToContain('access_token')
        ->expectsOutputToContain('CertFlow/1.0 (+https://parceiros.exemplo.test)')
        ->expectsOutputToContain('services.asaas.api_key (lê ASAAS_API_KEY)')
        ->expectsOutputToContain('services.asaas.base_url (lê ASAAS_BASE_URL)')
        ->expectsOutputToContain('.env (ASAAS_API_KEY), igual à config')
        ->expectsOutputToContain('GET /finance/balance')
        ->expectsOutputToContain('200')
        ->expectsOutputToContain('1234.56')
        ->expectsOutputToContain('Conexão com o Asaas OK')
        ->doesntExpectOutputToContain($apiKey)
        ->doesntExpectOutputToContain(mb_substr($apiKey, 0, 13))
        ->assertSuccessful();

    Http::assertSent(fn (ClientRequest $request) => $request->method() === 'GET'
        && $request->url() === 'https://api-sandbox.asaas.com/v3/finance/balance'
        && $request->header('access_token') === [$apiKey]
        && $request->header('User-Agent') === ['CertFlow/1.0 (+https://parceiros.exemplo.test)']);

    Log::shouldHaveReceived('info')->once()->withArgs(function (string $message, array $context) use ($apiKey) {
        $serialized = json_encode($context, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        return $message === 'asaas:check'
            && $context['base_url'] === 'https://api-sandbox.asaas.com/v3'
            && $context['api_key_prefix'] === mb_substr($apiKey, 0, 12).'…'
            && $context['api_key_length'] === mb_strlen($apiKey)
            && $context['auth_header_sent'] === 'access_token'
            && $context['user_agent_sent'] === 'CertFlow/1.0 (+https://parceiros.exemplo.test)'
            && $context['http_status'] === 200
            && str_contains($context['response_body'], '1234.56')
            && ! str_contains($serialized, $apiKey)
            && ! str_contains($serialized, mb_substr($apiKey, 0, 13));
    });
});

it('aceita outro endpoint de teste', function () {
    Http::fake(['*/myAccount/status' => Http::response(['general' => 'APPROVED'], 200)]);

    $this->artisan('asaas:check', ['--endpoint' => '/myAccount/status'])
        ->expectsOutputToContain('GET /myAccount/status')
        ->assertSuccessful();
});

it('explica o 401 com corpo vazio', function () {
    Log::spy();
    Http::fake(['*' => Http::response('', 401)]);

    $this->artisan('asaas:check')
        ->expectsOutputToContain('401')
        ->expectsOutputToContain('(vazio)')
        ->assertFailed();

    Log::shouldHaveReceived('info')->once()->withArgs(fn (string $message, array $context) => $message === 'asaas:check'
        && $context['http_status'] === 401
        && $context['response_body'] === '(vazio)'
        && collect($context['warnings'])->contains(fn (string $warning) => str_starts_with($warning, '401 com corpo vazio')));
});

it('avisa quando a chave de produção é usada com a URL do sandbox', function () {
    config(['services.asaas.api_key' => '$aact_prod_abcdefghijklmnop']);
    useAsaasCheckDotenv(['ASAAS_BASE_URL' => 'https://api-sandbox.asaas.com/v3', 'ASAAS_API_KEY' => '$aact_prod_abcdefghijklmnop']);
    Http::fake(['*' => Http::response('', 401)]);

    $this->artisan('asaas:check')
        ->expectsOutputToContain('a chave parece ser de produção')
        ->assertFailed();
});

it('avisa quando a URL base cai no padrão do sandbox por falta de ASAAS_BASE_URL no .env', function () {
    useAsaasCheckDotenv(['ASAAS_API_KEY' => ASAAS_CHECK_SANDBOX_KEY]);
    Http::fake(['*' => Http::response(['balance' => 0], 200)]);

    $this->artisan('asaas:check')
        ->expectsOutputToContain('padrão do config/services.php (sandbox)')
        ->expectsOutputToContain('ASAAS_BASE_URL não está no .env')
        ->assertSuccessful();
});

it('avisa quando a config efetiva não bate com o .env, sem mostrar nenhuma das chaves inteiras', function () {
    $dotenvKey = '$aact_hmlg_chaveNovaDoSandboxQueEstaNoDotenv';
    useAsaasCheckDotenv(['ASAAS_BASE_URL' => 'https://api.asaas.com/v3', 'ASAAS_API_KEY' => $dotenvKey]);
    Http::fake(['*' => Http::response('', 401)]);

    $this->artisan('asaas:check')
        ->expectsOutputToContain('DIFERENTE do .env (ASAAS_BASE_URL=https://api.asaas.com/v3)')
        ->expectsOutputToContain('DIFERENTE do .env (no .env: $aact_hmlg_c…')
        ->expectsOutputToContain('A config não bate com o .env')
        ->doesntExpectOutputToContain($dotenvKey)
        ->doesntExpectOutputToContain(ASAAS_CHECK_SANDBOX_KEY)
        ->assertFailed();
});

it('avisa sobre aspas ou espaços que sobraram na chave', function () {
    config(['services.asaas.api_key' => ' '.ASAAS_CHECK_SANDBOX_KEY]);
    Http::fake(['*' => Http::response('', 401)]);

    $this->artisan('asaas:check')
        ->expectsOutputToContain('espaços, quebra de linha ou aspas')
        ->assertFailed();
});

it('falha sem chamar o Asaas quando a chave não está configurada', function () {
    Log::spy();
    config(['services.asaas.api_key' => null]);
    useAsaasCheckDotenv(['ASAAS_BASE_URL' => 'https://api-sandbox.asaas.com/v3']);
    Http::fake();

    $this->artisan('asaas:check')
        ->expectsOutputToContain('(vazia)')
        ->expectsOutputToContain('0 caracteres')
        ->expectsOutputToContain('ASAAS_API_KEY ausente ou vazia no .env')
        ->assertFailed();

    Http::assertNothingSent();
    Log::shouldHaveReceived('info')->once()->withArgs(fn (string $message) => $message === 'asaas:check');
});

it('informa falha de conexão', function () {
    Http::fake(fn () => throw new ConnectionException('cURL error 6: Could not resolve host'));

    $this->artisan('asaas:check')
        ->expectsOutputToContain('Falha de conexão com o Asaas')
        ->assertFailed();
});
