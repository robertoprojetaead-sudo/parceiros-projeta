<?php

namespace App\Console\Commands;

use App\Services\Asaas\AsaasClient;
use Illuminate\Console\Command;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Diagnóstico da integração com o Asaas: faz um GET em /finance/balance com a
 * configuração atual e mostra a URL base, o prefixo e o tamanho da chave e o
 * status HTTP. Nunca imprime a chave inteira — só os 12 primeiros caracteres,
 * que bastam para conferir o ambiente ($aact_prod_ × $aact_hmlg_).
 */
class CheckAsaasConnection extends Command
{
    protected $signature = 'asaas:check';

    protected $description = 'Testa a conexão com o Asaas (GET /finance/balance) e mostra URL base, prefixo e tamanho da chave e status HTTP';

    private const KEY_PREFIX_LENGTH = 12;

    private const ENDPOINT = 'finance/balance';

    public function handle(): int
    {
        $baseUrl = (string) config('services.asaas.base_url');
        $apiKey = (string) config('services.asaas.api_key');

        $this->components->twoColumnDetail('URL base', $baseUrl !== '' ? $baseUrl : '(vazia)');
        $this->components->twoColumnDetail('Prefixo da chave', $apiKey !== '' ? Str::substr($apiKey, 0, self::KEY_PREFIX_LENGTH).'…' : '(vazia)');
        $this->components->twoColumnDetail('Tamanho da chave', Str::length($apiKey).' caracteres');

        foreach ($this->configurationWarnings($baseUrl, $apiKey) as $warning) {
            $this->components->warn($warning);
        }

        if ($baseUrl === '' || $apiKey === '') {
            $this->components->error('ASAAS_BASE_URL e ASAAS_API_KEY precisam estar preenchidas.');

            return self::FAILURE;
        }

        try {
            $response = Http::baseUrl($baseUrl)
                ->withHeaders(['access_token' => $apiKey])
                ->acceptJson()
                ->timeout(15)
                ->get(self::ENDPOINT);
        } catch (ConnectionException $exception) {
            $this->components->twoColumnDetail('Status HTTP', '(sem resposta)');
            $this->components->error('Falha de conexão com o Asaas: '.$exception->getMessage());

            return self::FAILURE;
        }

        $this->components->twoColumnDetail('Endpoint', 'GET /'.self::ENDPOINT);
        $this->components->twoColumnDetail('Status HTTP', (string) $response->status());

        if ($response->successful()) {
            $this->components->info('Conexão com o Asaas OK: a chave foi aceita.');

            return self::SUCCESS;
        }

        $this->components->error(AsaasClient::errorMessage($response, 'O Asaas recusou a chamada de teste.'));

        return self::FAILURE;
    }

    /**
     * Problemas comuns de configuração detectáveis sem chamar a API: espaços
     * ou aspas que sobraram no .env e chave de um ambiente usada no outro.
     *
     * @return list<string>
     */
    private function configurationWarnings(string $baseUrl, string $apiKey): array
    {
        $warnings = [];

        if ($apiKey !== trim($apiKey, " \t\n\r\0\x0B\"'")) {
            $warnings[] = 'A chave tem espaços ou aspas no início ou no fim. Confira o .env.';
        }

        $isSandboxUrl = str_contains($baseUrl, 'sandbox');

        if ($isSandboxUrl && str_starts_with($apiKey, '$aact_prod_')) {
            $warnings[] = 'A URL é do sandbox, mas a chave parece ser de produção.';
        }

        if (! $isSandboxUrl && $baseUrl !== '' && str_starts_with($apiKey, '$aact_hmlg_')) {
            $warnings[] = 'A URL é de produção, mas a chave parece ser do sandbox.';
        }

        return $warnings;
    }
}
