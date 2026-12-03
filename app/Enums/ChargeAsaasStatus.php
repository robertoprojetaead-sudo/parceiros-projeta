<?php

namespace App\Enums;

enum ChargeAsaasStatus: string
{
    case Pending = 'pending';
    case Paid = 'paid';
    case Overdue = 'overdue';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pendente',
            self::Paid => 'Paga',
            self::Overdue => 'Vencida',
            self::Cancelled => 'Cancelada',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Pending => 'info',
            self::Paid => 'success',
            self::Overdue => 'danger',
            self::Cancelled => 'neutral',
        };
    }

    /**
     * Regra do dossiê: paga/cancelada são estados finais no Asaas — sem edição.
     */
    public function canEdit(): bool
    {
        return match ($this) {
            self::Pending, self::Overdue => true,
            self::Paid, self::Cancelled => false,
        };
    }

    /**
     * Regra do dossiê: o Asaas não permite cancelar uma cobrança já paga.
     */
    public function canCancel(): bool
    {
        return match ($this) {
            self::Pending, self::Overdue => true,
            self::Paid, self::Cancelled => false,
        };
    }

    /**
     * Traduz o `status` de um payment do Asaas (consulta manual ou webhook)
     * para o nosso status interno — única fonte dessa tradução, usada tanto
     * por ChargeController::refreshStatus() quanto por AsaasWebhookController.
     */
    public static function fromAsaasPaymentStatus(?string $status): self
    {
        return match ($status) {
            'RECEIVED', 'CONFIRMED', 'RECEIVED_IN_CASH' => self::Paid,
            'OVERDUE' => self::Overdue,
            'DELETED', 'REFUNDED', 'CANCELLED' => self::Cancelled,
            default => self::Pending,
        };
    }
}
