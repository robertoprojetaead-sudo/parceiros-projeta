<?php

namespace App\Services\Asaas;

use App\Exceptions\AsaasApiException;
use App\Models\Partner;
use Carbon\CarbonInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Psr\Http\Message\RequestInterface;

/**
 * Wrapper fino sobre a API REST do Asaas (customers/payments). Nenhuma regra
 * de negócio mora aqui — só tradução de chamadas HTTP, autenticação e erro.
 *
 * Toda chamada passa por send(), que é o único lugar que fala com o Asaas —
 * garante que falha nenhuma (de conexão ou de resposta) sai daqui sem virar
 * uma entrada no log. Sem isso, um erro fica só na mensagem amigável do
 * toast e desaparece: ninguém consegue investigar depois (dossiê: "parceiro
 * não é criado no Asaas e nada é logado" — era exatamente essa lacuna).
 */
class AsaasClient
{
    /**
     * Nome do header de autenticação exigido pelo Asaas (exatamente assim,
     * em minúsculas e com sublinhado). Um nome diferente faz o Asaas
     * responder 401 com corpo vazio.
     */
    public const AUTH_HEADER = 'access_token';

    protected function client(): PendingRequest
    {
        return Http::baseUrl((string) config('services.asaas.base_url'))
            ->withHeaders([self::AUTH_HEADER => (string) config('services.asaas.api_key')])
            ->withUserAgent(self::userAgent())
            ->acceptJson();
    }

    /**
     * User-Agent enviado em toda chamada. O Asaas recomenda identificar a
     * aplicação (`nome/versão`) em vez do padrão do Guzzle. Se
     * ASAAS_USER_AGENT estiver vazia no .env, usa `CertFlow/1.0`.
     */
    public static function userAgent(): string
    {
        $userAgent = trim((string) config('services.asaas.user_agent'));

        return $userAgent !== '' ? $userAgent : 'CertFlow/1.0';
    }

    /**
     * Chamada de diagnóstico usada pelo `asaas:check`: usa exatamente a
     * mesma configuração das chamadas reais (URL base, header de
     * autenticação, User-Agent), mas não lança nem loga erro HTTP — devolve
     * a resposta como veio. `$onRequest` recebe os headers efetivamente
     * enviados (nome => valores), antes da resposta; quem chama decide o
     * que mostrar e nunca deve exibir o valor de `access_token`.
     *
     * @param  callable(array<string, array<string>>): void  $onRequest
     *
     * @throws ConnectionException
     */
    public function probe(string $endpoint, callable $onRequest): Response
    {
        return $this->client()
            ->timeout(15)
            ->withRequestMiddleware(function (RequestInterface $request) use ($onRequest): RequestInterface {
                $onRequest($request->getHeaders());

                return $request;
            })
            ->get($endpoint);
    }

    public function createCustomer(Partner $partner): string
    {
        $response = $this->send(
            'post',
            'customers',
            [
                'name' => $partner->company_name,
                'cpfCnpj' => preg_replace('/\D/', '', $partner->cnpj),
                'email' => $partner->notify_email ?: $partner->email,
                'phone' => $partner->phone,
                'notificationDisabled' => true,
            ],
            'Não foi possível cadastrar o parceiro no Asaas.',
            ['partner_id' => $partner->id, 'partner_name' => $partner->name],
        );

        $customerId = $response->json('id');

        Log::info('Asaas: parceiro cadastrado como customer', [
            'partner_id' => $partner->id,
            'asaas_customer_id' => $customerId,
        ]);

        return $customerId;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listCustomerNotifications(string $customerId): array
    {
        $response = $this->send(
            'get',
            "customers/{$customerId}/notifications",
            [],
            'Não foi possível consultar as notificações do cliente no Asaas.',
            ['customer_id' => $customerId],
        );

        return $response->json('data') ?? [];
    }

    public function disableNotification(string $notificationId): void
    {
        $this->send(
            'put',
            "notifications/{$notificationId}",
            ['enabled' => false],
            'Não foi possível desativar uma notificação do cliente no Asaas.',
            ['notification_id' => $notificationId],
        );
    }

    /**
     * A instituição é quem se comunica com o parceiro sobre a cobrança — o
     * Asaas não deve enviar e-mail/SMS/WhatsApp/ligação por conta própria.
     */
    public function disableCustomerNotifications(string $customerId): void
    {
        foreach ($this->listCustomerNotifications($customerId) as $notification) {
            if (($notification['enabled'] ?? false) === false) {
                continue;
            }

            $this->disableNotification($notification['id']);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function createBoletoCharge(string $customerId, float $value, CarbonInterface $dueDate, string $description, string $externalReference): array
    {
        $split = $this->split($value);

        $response = $this->send(
            'post',
            'payments',
            [
                'customer' => $customerId,
                'billingType' => 'BOLETO',
                'value' => $value,
                'dueDate' => $dueDate->toDateString(),
                'description' => $description,
                'externalReference' => $externalReference,
                ...($split ? ['split' => [$split]] : []),
            ],
            'Não foi possível gerar a cobrança no Asaas.',
            ['customer_id' => $customerId, 'external_reference' => $externalReference, 'value' => $value],
        );

        return $response->json();
    }

    /**
     * Repasse fixo aplicado a toda cobrança — configurado via env
     * (PARTNER_WALLET_ID/PARTNER_SPLIT_PERCENTAGE), não mais por parceiro.
     *
     * Enviado como `fixedValue` (valor em reais), não `percentualValue`: o
     * custo de geração do boleto não pode ser descontado do parceiro. Com
     * `percentualValue` o Asaas desconta a taxa proporcionalmente de todos os
     * recebedores do split, reduzindo o valor repassado ao parceiro; com
     * `fixedValue` o parceiro recebe exatamente o valor calculado e a taxa
     * fica só por conta de quem gerou a cobrança (nossa conta principal).
     *
     * O Asaas sempre calcula o split sobre o valor líquido da cobrança
     * (bruto − taxa de emissão) e rejeita a chamada inteira se a soma dos
     * `fixedValue` ultrapassar esse líquido. Por isso limitamos o valor pedido
     * ao líquido estimado (`services.asaas.boleto_fee`): na imensa maioria das
     * cobranças a margem da instituição cobre a taxa e o parceiro recebe o
     * valor cheio; só nas cobranças muito pequenas, onde a margem não cobre a
     * taxa, o parceiro recebe o líquido disponível em vez do valor cheio —
     * evita que o Asaas rejeite a cobrança por causa do split.
     *
     * @return array{walletId: string, fixedValue: float}|null
     */
    private function split(float $value): ?array
    {
        $walletId = config('services.asaas.split_wallet_id');
        $percentage = config('services.asaas.split_percentage');

        if (! $walletId || $percentage === null || $percentage === '') {
            return null;
        }

        $desiredValue = round($value * (float) $percentage / 100, 2);
        $netValue = round($value - (float) config('services.asaas.boleto_fee'), 2);

        return [
            'walletId' => $walletId,
            'fixedValue' => min($desiredValue, max($netValue, 0.0)),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function updateCharge(string $asaasChargeId, float $value, CarbonInterface $dueDate): array
    {
        $response = $this->send(
            'put',
            "payments/{$asaasChargeId}",
            [
                'value' => $value,
                'dueDate' => $dueDate->toDateString(),
            ],
            'Não foi possível editar a cobrança no Asaas.',
            ['asaas_charge_id' => $asaasChargeId],
        );

        return $response->json();
    }

    public function cancelCharge(string $asaasChargeId): void
    {
        $this->send(
            'delete',
            "payments/{$asaasChargeId}",
            [],
            'Não foi possível cancelar a cobrança no Asaas.',
            ['asaas_charge_id' => $asaasChargeId],
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function find(string $asaasChargeId): array
    {
        $response = $this->send(
            'get',
            "payments/{$asaasChargeId}",
            [],
            'Não foi possível consultar a cobrança no Asaas.',
            ['asaas_charge_id' => $asaasChargeId],
        );

        return $response->json();
    }

    /**
     * Único ponto que efetivamente chama a API do Asaas — cobre os dois
     * jeitos de uma chamada falhar:
     *
     * 1. Falha de conexão (timeout, DNS, TLS) — o cliente HTTP nem chega a
     *    montar uma Response, lança ConnectionException direto. Sem esse
     *    catch aqui, essa exceção nunca vira AsaasApiException e escapa sem
     *    ser tratada por nenhum dos try/catch dos controllers/serviços.
     * 2. Falha de resposta (4xx/5xx) — vira AsaasApiException, como antes.
     *
     * As duas são logadas com o mesmo nível de detalhe (endpoint, payload
     * enviado, status/corpo da resposta quando existir) antes de virar
     * exceção, porque o texto da exceção é só a mensagem amigável do toast —
     * o log é a única fonte de diagnóstico completo.
     *
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $context
     */
    private function send(string $method, string $endpoint, array $payload, string $friendlyMessage, array $context = []): Response
    {
        $logContext = [...$context, 'endpoint' => $endpoint, 'http_method' => strtoupper($method)];

        try {
            $response = $this->client()->{$method}($endpoint, $payload);
        } catch (ConnectionException $exception) {
            Log::error('Asaas: falha de conexão', [
                ...$logContext,
                'payload' => $payload,
                'exception' => $exception->getMessage(),
            ]);

            throw new AsaasApiException("{$friendlyMessage} Falha de conexão com o Asaas.");
        }

        if ($response->failed()) {
            Log::error('Asaas: resposta de erro', [
                ...$logContext,
                'payload' => $payload,
                'status' => $response->status(),
                'response' => $response->json() ?? $response->body(),
            ]);

            throw new AsaasApiException(self::errorMessage($response, $friendlyMessage));
        }

        return $response;
    }

    /**
     * Mensagem exibida ao usuário (toast) para uma resposta de erro do Asaas.
     * Começa sempre pela operação que falhou e diz o que fazer:
     *
     * - 401: o Asaas recusou a chave de API (errada, vazia, revogada ou de
     *   outro ambiente — chave de produção no sandbox e vice-versa). O Asaas
     *   costuma responder 401 com corpo vazio, então a mensagem não depende
     *   do corpo;
     * - 400: erro de validação — mostra o(s) motivo(s) que o Asaas devolveu
     *   em `errors[].description` (ex.: CPF/CNPJ inválido);
     * - demais: a mensagem genérica da operação, com o status HTTP.
     */
    public static function errorMessage(Response $response, string $friendlyMessage): string
    {
        if ($response->status() === 401) {
            return "{$friendlyMessage} O Asaas recusou a chave de API (HTTP 401). Confira se ASAAS_API_KEY está correta e é do mesmo ambiente de ASAAS_BASE_URL (sandbox ou produção); no servidor, rode php artisan asaas:check.";
        }

        if ($response->status() === 400) {
            $errors = $response->json('errors');
            $descriptions = is_array($errors) ? array_column($errors, 'description') : [];
            $reasons = implode(' ', array_filter($descriptions, fn ($description) => is_string($description) && $description !== ''));

            return $reasons !== ''
                ? "{$friendlyMessage} O Asaas recusou os dados enviados (HTTP 400): {$reasons}"
                : "{$friendlyMessage} O Asaas recusou os dados enviados (HTTP 400), sem informar o motivo.";
        }

        return "{$friendlyMessage} (HTTP {$response->status()})";
    }
}
