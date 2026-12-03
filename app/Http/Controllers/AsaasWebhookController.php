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
        if (! $this->hasValidToken($request)) {
            Log::warning('Webhook do Asaas rejeitado: token de autenticação inválido.');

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

    private function hasValidToken(Request $request): bool
    {
        $expected = (string) config('services.asaas.webhook_token');
        $provided = (string) $request->header('asaas-access-token');

        return $expected !== '' && hash_equals($expected, $provided);
    }
}
