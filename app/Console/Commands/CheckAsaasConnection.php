<?php

namespace App\Console\Commands;

use App\Services\Asaas\AsaasClient;
use Dotenv\Dotenv;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Diagnóstico da integração com o Asaas: confere de onde vêm a URL base e a
 * chave (config × .env × padrão do config/services.php), faz uma chamada de
 * teste (GET /finance/balance por padrão) com exatamente a mesma
 * configuração das chamadas reais e mostra/loga o resultado.
 *
 * Nunca imprime nem loga a chave inteira — só os 12 primeiros caracteres,
 * que bastam para conferir o ambiente ($aact_prod_ × $aact_hmlg_), e o
 * tamanho.
 */
class CheckAsaasConnection extends Command
{
    protected $signature = 'asaas:check
        {--endpoint=finance/balance : Endpoint GET usado no teste (ex.: myAccount/status)}';

    protected $description = 'Diagnostica a integração com o Asaas: config × .env, header de autenticação, User-Agent e uma chamada GET de teste';

    private const KEY_PREFIX_LENGTH = 12;

    private const BODY_LOG_LIMIT = 2000;

    /** Padrão de `services.asaas.base_url` quando ASAAS_BASE_URL não está definida. */
    public const DEFAULT_BASE_URL = 'https://api-sandbox.asaas.com/v3';

    public function handle(AsaasClient $asaas): int
    {
        $baseUrl = (string) config('services.asaas.base_url');
        $apiKey = (string) config('services.asaas.api_key');
        $endpoint = ltrim((string) $this->option('endpoint'), '/');
        $dotenv = $this->readDotenv();

        $report = [
            'config_cached' => app()->configurationIsCached(),
            'env_file' => $dotenv === null ? 'ausente ou ilegível' : app()->environmentFilePath(),
            'base_url' => $baseUrl,
            'base_url_config_key' => 'services.asaas.base_url (lê ASAAS_BASE_URL)',
            'base_url_source' => $this->baseUrlSource($baseUrl, $dotenv),
            'base_url_environment' => $this->urlEnvironment($baseUrl),
            'api_key_config_key' => 'services.asaas.api_key (lê ASAAS_API_KEY)',
            'api_key_prefix' => $this->keyPrefix($apiKey),
            'api_key_length' => Str::length($apiKey),
            'api_key_source' => $this->apiKeySource($apiKey, $dotenv),
            'api_key_environment' => $this->keyEnvironment($apiKey),
            'auth_header' => AsaasClient::AUTH_HEADER,
            'user_agent' => AsaasClient::userAgent(),
            'endpoint' => 'GET /'.$endpoint,
            'http_status' => null,
            'response_body' => null,
        ];

        $warnings = $this->configurationWarnings($baseUrl, $apiKey, $dotenv, $report['config_cached']);

        if ($baseUrl === '' || $apiKey === '') {
            $warnings[] = 'ASAAS_BASE_URL e ASAAS_API_KEY precisam estar preenchidas. Nenhuma chamada foi feita.';
            $report['warnings'] = $warnings;
            $this->printReport($report);
            Log::info('asaas:check', $report);

            return self::FAILURE;
        }

        try {
            $response = $asaas->probe($endpoint, function (array $headers) use (&$report): void {
                $report = [...$report, ...$this->sentHeaderSummary($headers)];
            });
        } catch (ConnectionException $exception) {
            $report['http_status'] = 'sem resposta';
            $report['response_body'] = 'Falha de conexão: '.$exception->getMessage();
            $report['warnings'] = $warnings;
            $this->printReport($report);
            Log::info('asaas:check', $report);
            $this->components->error('Falha de conexão com o Asaas: '.$exception->getMessage());

            return self::FAILURE;
        }

        $body = $response->body();
        $report['http_status'] = $response->status();
        $report['response_body'] = $body === '' ? '(vazio)' : Str::limit($body, self::BODY_LOG_LIMIT);

        if ($response->status() === 401) {
            $warnings[] = $body === ''
                ? '401 com corpo vazio: o Asaas não reconheceu a chave. Causas comuns: chave de outro ambiente (sandbox × produção), chave revogada ou recém-gerada sem ter sido copiada inteira, caractere a mais ou a menos, ou config em cache com a chave antiga.'
                : '401: o Asaas recusou a chave de API.';
        }

        $report['warnings'] = $warnings;
        $this->printReport($report);
        Log::info('asaas:check', $report);

        if ($response->successful()) {
            $this->components->info('Conexão com o Asaas OK: a chave foi aceita.');

            return self::SUCCESS;
        }

        $this->components->error(AsaasClient::errorMessage($response, 'O Asaas recusou a chamada de teste.'));

        return self::FAILURE;
    }

    /**
     * @param  array<string, mixed>  $report
     */
    private function printReport(array $report): void
    {
        $this->components->twoColumnDetail('<fg=gray>Configuração</>');
        $this->components->twoColumnDetail('Config em cache (bootstrap/cache/config.php)', $report['config_cached'] ? 'sim' : 'não');
        $this->components->twoColumnDetail('Arquivo .env', (string) $report['env_file']);
        $this->components->twoColumnDetail('URL base efetiva', $report['base_url'] !== '' ? $report['base_url'] : '(vazia)');
        $this->components->twoColumnDetail('  chave de config', $report['base_url_config_key']);
        $this->components->twoColumnDetail('  origem', $report['base_url_source']);
        $this->components->twoColumnDetail('  ambiente', $report['base_url_environment']);
        $this->components->twoColumnDetail('Chave (12 primeiros caracteres)', $report['api_key_prefix']);
        $this->components->twoColumnDetail('  tamanho', $report['api_key_length'].' caracteres');
        $this->components->twoColumnDetail('  chave de config', $report['api_key_config_key']);
        $this->components->twoColumnDetail('  origem', $report['api_key_source']);
        $this->components->twoColumnDetail('  ambiente', $report['api_key_environment']);

        $this->components->twoColumnDetail('<fg=gray>Requisição</>');
        $this->components->twoColumnDetail('Header de autenticação enviado', $report['auth_header_sent'] ?? $report['auth_header']);
        $this->components->twoColumnDetail('User-Agent enviado', $report['user_agent_sent'] ?? $report['user_agent']);
        $this->components->twoColumnDetail('Endpoint', $report['endpoint']);
        $this->components->twoColumnDetail('Status HTTP', $report['http_status'] === null ? '(não chamado)' : (string) $report['http_status']);

        if ($report['response_body'] !== null) {
            $this->line('  Corpo da resposta: '.$report['response_body']);
        }

        foreach ($report['warnings'] ?? [] as $warning) {
            $this->components->warn($warning);
        }
    }

    /**
     * O que de fato saiu na requisição: o nome do header de autenticação e o
     * User-Agent. O valor do header de autenticação nunca entra aqui.
     *
     * @param  array<string, array<string>>  $headers
     * @return array{auth_header_sent: string, user_agent_sent: string, header_names_sent: list<string>}
     */
    private function sentHeaderSummary(array $headers): array
    {
        $names = array_keys($headers);
        $authHeader = collect($names)->first(fn (string $name) => strtolower($name) === AsaasClient::AUTH_HEADER);
        $userAgent = collect($headers)->first(fn (array $values, string $name) => strtolower($name) === 'user-agent');

        return [
            'auth_header_sent' => $authHeader ?? '(nenhum: o header access_token não foi enviado)',
            'user_agent_sent' => $userAgent ? implode(', ', $userAgent) : '(nenhum)',
            'header_names_sent' => $names,
        ];
    }

    /**
     * Variáveis do .env como o Laravel as lê (mesmo parser), sem passar
     * pelo cache de config nem pelas variáveis de ambiente do processo.
     *
     * @return array<string, string|null>|null
     */
    private function readDotenv(): ?array
    {
        $path = app()->environmentFilePath();

        if (! is_file($path) || ! is_readable($path)) {
            return null;
        }

        try {
            return Dotenv::parse((string) file_get_contents($path));
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @param  array<string, string|null>|null  $dotenv
     */
    private function baseUrlSource(string $baseUrl, ?array $dotenv): string
    {
        $dotenvValue = $dotenv['ASAAS_BASE_URL'] ?? null;

        if ($dotenvValue !== null && $dotenvValue !== '') {
            return $dotenvValue === $baseUrl
                ? '.env (ASAAS_BASE_URL)'
                : 'DIFERENTE do .env (ASAAS_BASE_URL='.$dotenvValue.')';
        }

        if ($baseUrl === self::DEFAULT_BASE_URL) {
            return 'padrão do config/services.php (sandbox): ASAAS_BASE_URL não está no .env';
        }

        return 'fora do .env (variável de ambiente do servidor ou config em cache)';
    }

    /**
     * @param  array<string, string|null>|null  $dotenv
     */
    private function apiKeySource(string $apiKey, ?array $dotenv): string
    {
        $dotenvValue = $dotenv['ASAAS_API_KEY'] ?? null;

        if ($dotenvValue !== null && $dotenvValue !== '') {
            return $dotenvValue === $apiKey
                ? '.env (ASAAS_API_KEY), igual à config'
                : 'DIFERENTE do .env (no .env: '.$this->keyPrefix($dotenvValue).', '.Str::length($dotenvValue).' caracteres)';
        }

        if ($apiKey === '') {
            return 'não definida: ASAAS_API_KEY ausente ou vazia no .env';
        }

        return 'fora do .env (variável de ambiente do servidor ou config em cache)';
    }

    private function keyPrefix(string $apiKey): string
    {
        return $apiKey !== '' ? Str::substr($apiKey, 0, self::KEY_PREFIX_LENGTH).'…' : '(vazia)';
    }

    private function urlEnvironment(string $baseUrl): string
    {
        return match (true) {
            $baseUrl === '' => 'desconhecido',
            str_contains($baseUrl, 'sandbox') => 'sandbox',
            str_contains($baseUrl, 'api.asaas.com') => 'produção',
            default => 'desconhecido',
        };
    }

    private function keyEnvironment(string $apiKey): string
    {
        return match (true) {
            str_starts_with($apiKey, '$aact_hmlg_') => 'sandbox ($aact_hmlg_)',
            str_starts_with($apiKey, '$aact_prod_') => 'produção ($aact_prod_)',
            default => 'desconhecido',
        };
    }

    /**
     * Problemas de configuração detectáveis sem chamar a API.
     *
     * @param  array<string, string|null>|null  $dotenv
     * @return list<string>
     */
    private function configurationWarnings(string $baseUrl, string $apiKey, ?array $dotenv, bool $configCached): array
    {
        $warnings = [];

        if ($apiKey !== '' && $apiKey !== trim($apiKey, " \t\n\r\0\x0B\"'")) {
            $warnings[] = 'A chave tem espaços, quebra de linha ou aspas no início ou no fim. Confira o .env.';
        }

        if ($apiKey !== '' && ! str_starts_with($apiKey, '$aact_')) {
            $warnings[] = 'A chave não começa com "$aact_". Se o "$" inicial sumiu, ela foi cortada ao ser colada ou interpretada pelo shell.';
        }

        $urlEnvironment = $this->urlEnvironment($baseUrl);

        if ($urlEnvironment === 'sandbox' && str_starts_with($apiKey, '$aact_prod_')) {
            $warnings[] = 'A URL é do sandbox, mas a chave parece ser de produção.';
        }

        if ($urlEnvironment === 'produção' && str_starts_with($apiKey, '$aact_hmlg_')) {
            $warnings[] = 'A URL é de produção, mas a chave parece ser do sandbox.';
        }

        if ($baseUrl !== '' && ! preg_match('#^https://[^/]+/v3/?$#', $baseUrl)) {
            $warnings[] = 'A URL base deveria ser https://api-sandbox.asaas.com/v3 (sandbox) ou https://api.asaas.com/v3 (produção).';
        }

        $dotenvKey = $dotenv['ASAAS_API_KEY'] ?? null;
        $dotenvUrl = $dotenv['ASAAS_BASE_URL'] ?? null;
        $differsFromDotenv = ($dotenvKey !== null && $dotenvKey !== '' && $dotenvKey !== $apiKey)
            || ($dotenvUrl !== null && $dotenvUrl !== '' && $dotenvUrl !== $baseUrl);

        if ($differsFromDotenv) {
            $warnings[] = $configCached
                ? 'A config em cache não bate com o .env. Rode php artisan config:clear (ou config:cache de novo) depois de mudar o .env.'
                : 'A config não bate com o .env: alguma variável de ambiente do servidor/PHP-FPM está sobrescrevendo (o .env não sobrescreve variáveis que já existem no ambiente).';
        } elseif ($configCached) {
            $warnings[] = 'A config está em cache: mudanças no .env só valem depois de php artisan config:clear (ou config:cache de novo).';
        }

        if ($dotenv !== null && ($dotenvUrl === null || $dotenvUrl === '') && $baseUrl === self::DEFAULT_BASE_URL) {
            $warnings[] = 'ASAAS_BASE_URL não está no .env, então vale o padrão do sandbox. Em produção, defina a URL explicitamente.';
        }

        return $warnings;
    }
}
