<?php

namespace App\Services\Charges;

use App\Enums\ChargeAsaasStatus;
use App\Enums\ChargeType;
use App\Exceptions\AsaasApiException;
use App\Exceptions\InvalidBillingModalityException;
use App\Exceptions\MissingSchoolClassDurationException;
use App\Exceptions\MonthlyChargeAlreadyClosedException;
use App\Exceptions\NoBillableEnrollmentsException;
use App\Models\Charge;
use App\Models\SchoolClass;
use App\Services\Asaas\AsaasClient;
use Carbon\CarbonInterface;

/**
 * Fecha a competência mensal de uma turma: calcula uma parcela fixa a partir
 * do valor do curso, da quantidade de matrículas elegíveis naquele momento e
 * da duração (em meses) da turma — não depende de mensalidade paga lançada
 * manualmente. Fórmula:
 *
 *   valor_total_da_turma = curso.total_value × matrículas elegíveis
 *   valor_total_de_certificação = valor_total_da_turma × percentual_de_certificação
 *   parcela_mensal = valor_total_de_certificação / turma.duration_months
 *
 * Usado tanto pelo fechamento manual (ChargeController::generateFromSchoolClass)
 * quanto pelo fechamento automático mensal
 * (App\Console\Commands\CloseMonthlyCompetencies).
 */
class MonthlyChargeGenerator
{
    public function __construct(
        private readonly AsaasClient $asaas,
        private readonly AsaasCustomerResolver $customerResolver,
        private readonly ChargeNotifier $chargeNotifier,
    ) {}

    /**
     * @throws InvalidBillingModalityException
     * @throws MonthlyChargeAlreadyClosedException
     * @throws MissingSchoolClassDurationException
     * @throws NoBillableEnrollmentsException
     * @throws AsaasApiException
     */
    public function generate(SchoolClass $schoolClass, CarbonInterface $referenceMonth, ?int $createdBy = null): Charge
    {
        $schoolClass->loadMissing('course.partner', 'course.billingModality');
        $course = $schoolClass->course;

        if ($course->billingModality->charge_type !== ChargeType::Monthly) {
            throw new InvalidBillingModalityException;
        }

        $alreadyClosed = Charge::query()
            ->where('school_class_id', $schoolClass->id)
            ->where('type', ChargeType::Monthly)
            ->whereDate('reference_month', $referenceMonth)
            ->exists();

        if ($alreadyClosed) {
            throw new MonthlyChargeAlreadyClosedException;
        }

        if ($schoolClass->duration_months === null) {
            throw new MissingSchoolClassDurationException;
        }

        $studentCount = $schoolClass->enrollments()->relevantForCompletion()->count();

        if ($studentCount === 0) {
            throw new NoBillableEnrollmentsException;
        }

        $partner = $course->partner;
        $percentage = (float) $course->certification_percentage;
        $totalValueForClass = (float) $course->total_value * $studentCount;
        $baseValue = $totalValueForClass / $schoolClass->duration_months;
        $chargedValue = round($baseValue * $percentage / 100, 2);
        $dueDate = now()->addDays((int) config('services.asaas.default_due_days'));

        $customerId = $this->customerResolver->resolve($partner);

        $payment = $this->asaas->createBoletoCharge(
            $customerId,
            $chargedValue,
            $dueDate,
            "Cobrança mensal — {$course->name} ({$referenceMonth->format('m/Y')})",
            "school-class:{$schoolClass->id}:{$referenceMonth->format('Y-m')}",
        );

        $charge = Charge::create([
            'partner_id' => $partner->id,
            'course_id' => $course->id,
            'school_class_id' => $schoolClass->id,
            'type' => ChargeType::Monthly,
            'reference_month' => $referenceMonth,
            'base_value' => $baseValue,
            'applied_percentage' => $percentage,
            'charged_value' => $chargedValue,
            'due_date' => $dueDate,
            'asaas_charge_id' => $payment['id'],
            'boleto_url' => $payment['invoiceUrl'] ?? $payment['bankSlipUrl'] ?? null,
            'asaas_status' => ChargeAsaasStatus::Pending,
            'created_by' => $createdBy,
        ]);

        $this->chargeNotifier->notifyPartner($charge);

        return $charge;
    }
}
