<?php

namespace App\Services\Charges;

use App\Mail\ChargeGeneratedMail;
use App\Models\Charge;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Avisa o parceiro por e-mail sempre que uma cobrança é gerada — à vista
 * (individual ou em lote, ver ChargeController) ou mensal (ver
 * MonthlyChargeGenerator) — e também no reenvio manual disparado pelo
 * usuário (ver ChargeController::resend()). Nunca lança: uma falha de e-mail
 * não pode derrubar a resposta ao usuário — só é logada, mesmo espírito de
 * AsaasClient::send(). O booleano de retorno existe para o reenvio manual
 * poder mostrar sucesso/erro ao usuário; os disparos automáticos o ignoram.
 *
 * Fase 2: o e-mail leva o relatório em PDF; `report_sent_at` registra o
 * envio, e o fechamento automático avisa o Financeiro quando ficou vazio.
 */
class ChargeNotifier
{
    public function notifyPartner(Charge $charge): bool
    {
        $charge->loadMissing('partner', 'course', 'schoolClass', 'items');
        $partner = $charge->partner;
        $email = $partner->notify_email ?: $partner->email;

        try {
            Mail::to($email)->send(new ChargeGeneratedMail($charge));

            $charge->forceFill(['report_sent_at' => now()])->save();

            return true;
        } catch (Throwable $exception) {
            Log::error('Não foi possível notificar o parceiro sobre a cobrança gerada.', [
                'charge_id' => $charge->id,
                'partner_id' => $partner->id,
                'email' => $email,
                'exception' => $exception->getMessage(),
            ]);

            return false;
        }
    }
}
