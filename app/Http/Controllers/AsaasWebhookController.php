<?php

namespace App\Http\Controllers;

use App\Enums\ChargeAsaasStatus;
use App\Models\Charge;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Recebe as notificações de status de pagamento do Asaas (dossiê §10 —
 * "validação de assinatura nos webhooks de status de pagamento"). O Asaas não
 * assina o payload; autentica por um token estático enviado no header
 * `asaas-access-token`, o mesmo configurado no painel ao cadastrar a URL.
 *
 * Sempre responde 200 depois de autenticado — mesmo para eventos que não
 * reconhecemos — para o Asaas não ficar reenviando; só token inválido
 * devolve 401, sinal de que a URL foi mal configurada no painel.
 */
class AsaasWebhookController extends Controller
{
    public function handle(Request $request): JsonResponse
    {
        $expected = $this->configuredToken();
        $provided = $this->providedToken($request);

        if ($expected === '' || ! hash_equals($expected, $provided)) {
            Log::warning('Webhook do Asaas rejeitado: token de autenticação inválido.', [
                'header_present' => $request->headers->has('asaas-access-token'),
                'header_empty' => $provided === '',
                'received_token_length' => strlen($provided),
                'configured_token_length' => strlen($expected),
                'configured_token_empty' => $expected === '',
                'header_names' => array_keys($request->headers->all()),
                'ip' => $request->ip(),
                'user_agent' => $request->userAgent(),
            ]);

            return response()->json(['message' => 'Invalid token.'], 401);
        }

        $paymentId = $request->string('payment.id')->toString();

        if ($paymentId === '') {
            return response()->json(['message' => 'OK']);
        }

        $charge = Charge::where('asaas_charge_id', $paymentId)->first();

        if (! $charge) {
            Log::info('Webhook do Asaas ignorado: cobrança não encontrada.', [
                'event' => $request->input('event'),
                'payment_id' => $paymentId,
            ]);

            return response()->json(['message' => 'OK']);
        }

        $charge->update([
            'asaas_status' => ChargeAsaasStatus::fromAsaasPaymentStatus($request->input('payment.status')),
        ]);

        return response()->json(['message' => 'OK']);
    }

    /**
     * Token configurado em ASAAS_WEBHOOK_TOKEN (sempre via config(), para
     * funcionar com config:cache). Remove espaços, quebras de linha (inclusive
     * \r de .env salvo no Windows) e um par de aspas em volta, que aparecem
     * quando o valor é colado no editor de ambiente do Forge.
     */
    private function configuredToken(): string
    {
        return $this->normalizeToken((string) config('services.asaas.webhook_token'));
    }

    /**
     * Token recebido no header `asaas-access-token` (o nome do header não
     * diferencia maiúsculas de minúsculas).
     */
    private function providedToken(Request $request): string
    {
        return $this->normalizeToken((string) $request->header('asaas-access-token', ''));
    }

    private function normalizeToken(string $token): string
    {
        $token = trim($token);

        if (strlen($token) >= 2 && in_array($token[0], ['"', "'"], true) && $token[-1] === $token[0]) {
            $token = trim(substr($token, 1, -1));
        }

        return $token;
    }
}
