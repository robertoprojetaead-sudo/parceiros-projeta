<?php

namespace App\Services\Charges;

use App\Models\Partner;
use App\Services\Asaas\AsaasClient;

/**
 * Resolve (criando no Asaas se preciso) o customer de um parceiro — usado
 * por toda rotina de geração de cobrança (única, mensal, lote, fechamento
 * automático de competência).
 */
class AsaasCustomerResolver
{
    public function __construct(private readonly AsaasClient $asaas) {}

    /**
     * Também garante, a cada resolução, que o Asaas não envie notificações
     * próprias (e-mail/SMS/WhatsApp/ligação) ao parceiro — o Asaas cobra o
     * parceiro por essas notificações, então isso não pode falhar
     * silenciosamente: se não for possível confirmar que estão desativadas,
     * a exceção sobe e bloqueia a geração da cobrança (mesmo tratamento dado
     * a qualquer outra falha de API do Asaas).
     */
    public function resolve(Partner $partner): string
    {
        $customerId = $partner->asaas_customer_id;

        if (! $customerId) {
            $customerId = $this->asaas->createCustomer($partner);
            $partner->update(['asaas_customer_id' => $customerId]);
        }

        $this->asaas->disableCustomerNotifications($customerId);

        return $customerId;
    }
}
