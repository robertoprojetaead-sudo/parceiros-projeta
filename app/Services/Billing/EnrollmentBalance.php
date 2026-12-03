<?php

namespace App\Services\Billing;

use App\Enums\ChargeAsaasStatus;
use App\Models\Charge;
use App\Models\ChargeItem;
use App\Models\Enrollment;
use Illuminate\Support\Facades\DB;

/**
 * Saldo de um aluno na modalidade mensal: valor integral (valor do curso ×
 * percentual, congelado na última linha de cobrança da turma) menos a soma
 * das partes dele em cobranças PAGAS. É a trava do certificado: sem saldo
 * zerado, o certificado não sai — a última parcela paga não basta.
 */
class EnrollmentBalance
{
    public function fullValueCents(Enrollment $enrollment): int
    {
        $snapshot = ChargeItem::query()
            ->where('school_class_id', $enrollment->school_class_id)
            ->latest('id')
            ->value('per_student_value');

        if ($snapshot !== null) {
            return Money::toCents((string) $snapshot);
        }

        $course = $enrollment->schoolClass->course;

        return BillingCalculator::amountPerStudent(Money::toCents($course->total_value), $course->certification_percentage);
    }

    public function paidFractions(Enrollment $enrollment): int
    {
        return DB::table('charge_enrollment')
            ->join('charges', 'charges.id', '=', 'charge_enrollment.charge_id')
            ->where('charge_enrollment.enrollment_id', $enrollment->id)
            ->where('charges.asaas_status', ChargeAsaasStatus::Paid->value)
            ->whereNotNull('charge_enrollment.amount')
            ->pluck('charge_enrollment.amount')
            ->sum(fn ($amount) => Money::decimalToFractions((string) $amount));
    }

    /** Saldo em aberto, em centavos (0 = quitado). */
    public function openBalanceCents(Enrollment $enrollment): int
    {
        $balance = BillingCalculator::openBalance($this->fullValueCents($enrollment), $this->paidFractions($enrollment));

        return Money::divRound($balance, Money::FRACTIONS_PER_CENT);
    }

    public function isPaidUp(Enrollment $enrollment): bool
    {
        return $this->openBalanceCents($enrollment) === 0;
    }

    /** Cobrança paga mais recente do aluno — vinculada ao certificado. */
    public function latestPaidCharge(Enrollment $enrollment): ?Charge
    {
        return Charge::query()
            ->where('asaas_status', ChargeAsaasStatus::Paid)
            ->whereHas('enrollments', fn ($query) => $query->where('enrollments.id', $enrollment->id))
            ->orderByDesc('reference_month')
            ->orderByDesc('id')
            ->first();
    }
}
