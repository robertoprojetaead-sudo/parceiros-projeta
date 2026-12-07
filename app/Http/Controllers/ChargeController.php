<?php

namespace App\Http\Controllers;

use App\Enums\ChargeAsaasStatus;
use App\Enums\ChargeHistoryAction;
use App\Enums\ChargeType;
use App\Enums\EnrollmentStatus;
use App\Exceptions\AsaasApiException;
use App\Exceptions\InvalidBillingModalityException;
use App\Exceptions\MissingSchoolClassDurationException;
use App\Exceptions\MonthlyChargeAlreadyClosedException;
use App\Exceptions\NoBillableEnrollmentsException;
use App\Http\Requests\GenerateBulkChargeRequest;
use App\Http\Requests\GenerateMonthlyChargeRequest;
use App\Http\Requests\UpdateChargeRequest;
use App\Models\Charge;
use App\Models\ChargeHistory;
use App\Models\Enrollment;
use App\Models\Partner;
use App\Models\SchoolClass;
use App\Services\Asaas\AsaasClient;
use App\Services\Billing\BillingCalculator;
use App\Services\Billing\Money;
use App\Services\Charges\AsaasCustomerResolver;
use App\Services\Charges\AsaasDescription;
use App\Services\Charges\ChargeNotifier;
use App\Services\Charges\MonthlyChargeGenerator;
use App\Services\Reports\ChargeReportPdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class ChargeController extends Controller
{
    public function __construct(
        private readonly AsaasClient $asaas,
        private readonly AsaasCustomerResolver $customerResolver,
        private readonly MonthlyChargeGenerator $monthlyChargeGenerator,
        private readonly ChargeNotifier $chargeNotifier,
    ) {
        $this->authorizeResource(Charge::class, 'charge');
    }

    /**
     * `edit` aqui é a tela de detalhes da cobrança — leitura, não escrita —
     * então usa a habilidade `view` (charges.view) em vez do padrão `update`
     * do Laravel, para que o papel Consulta possa abri-la.
     *
     * @return array<string, string>
     */
    protected function resourceAbilityMap(): array
    {
        return array_merge(parent::resourceAbilityMap(), [
            'edit' => 'view',
        ]);
    }

    public function index(Request $request): Response
    {
        $partnerId = $request->integer('partner_id') ?: null;
        $type = $request->string('type')->trim()->toString();
        $asaasStatus = $request->string('asaas_status')->trim()->toString();

        $charges = Charge::query()
            ->with('partner', 'course', 'schoolClass', 'enrollment.student')
            ->when($partnerId, fn ($query) => $query->where('partner_id', $partnerId))
            ->when($type !== '', fn ($query) => $query->where('type', $type))
            ->when($asaasStatus !== '', fn ($query) => $query->where('asaas_status', $asaasStatus))
            ->orderByDesc('created_at')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('charges/Index', [
            'charges' => $charges,
            'filters' => [
                'partner_id' => $partnerId,
                'type' => $type !== '' ? $type : null,
                'asaas_status' => $asaasStatus !== '' ? $asaasStatus : null,
            ],
            'partners' => Partner::query()->orderBy('name')->get(['id', 'name']),
            'heldCharges' => Charge::query()->awaitingRelease()->with('partner')->orderBy('held_at')->get(),
        ]);
    }

    public function edit(Charge $charge): Response
    {
        $charge->load('partner', 'course', 'schoolClass', 'histories.user', 'items.schoolClass', 'items.course', 'releasedBy');

        return Inertia::render('charges/Edit', [
            'charge' => $charge,
        ]);
    }

    public function update(UpdateChargeRequest $request, Charge $charge): RedirectResponse
    {
        if ($charge->isAwaitingRelease()) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Boleto retido: confirme o envio ou cancele antes de editar.']);

            return back();
        }

        $previousChargedValue = $charge->charged_value;
        $previousDueDate = $charge->due_date;

        try {
            $this->asaas->updateCharge(
                $charge->asaas_charge_id,
                (float) $request->validated('charged_value'),
                Carbon::parse($request->validated('due_date')),
            );
        } catch (AsaasApiException $exception) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $exception->getMessage()]);

            return back();
        }

        $charge->update($request->validated());

        ChargeHistory::create([
            'charge_id' => $charge->id,
            'user_id' => $request->user()->id,
            'action' => ChargeHistoryAction::Edited,
            'previous_charged_value' => $previousChargedValue,
            'previous_due_date' => $previousDueDate,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Cobrança atualizada.']);

        return back();
    }

    public function destroy(Request $request, Charge $charge): RedirectResponse
    {
        // Boleto retido ainda não existe no Asaas: cancela só aqui.
        if ($charge->asaas_charge_id) {
            try {
                $this->asaas->cancelCharge($charge->asaas_charge_id);
            } catch (AsaasApiException $exception) {
                Inertia::flash('toast', ['type' => 'error', 'message' => $exception->getMessage()]);

                return back();
            }
        }

        $charge->update(['asaas_status' => ChargeAsaasStatus::Cancelled]);

        ChargeHistory::create([
            'charge_id' => $charge->id,
            'user_id' => $request->user()->id,
            'action' => ChargeHistoryAction::Cancelled,
            'previous_charged_value' => $charge->charged_value,
            'previous_due_date' => $charge->due_date,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Cobrança cancelada.']);

        return back();
    }

    /**
     * Consulta o status atual no Asaas e sincroniza localmente — enquanto não
     * há webhook, é assim que o financeiro confirma se uma cobrança foi paga.
     */
    public function refreshStatus(Charge $charge): RedirectResponse
    {
        $this->authorize('create', Charge::class);

        if (! $charge->asaas_charge_id) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Esta cobrança ainda não foi enviada ao Asaas.']);

            return back();
        }

        try {
            $payment = $this->asaas->find($charge->asaas_charge_id);
        } catch (AsaasApiException $exception) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $exception->getMessage()]);

            return back();
        }

        $charge->update(['asaas_status' => ChargeAsaasStatus::fromAsaasPaymentStatus($payment['status'] ?? null)]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Status sincronizado com o Asaas.']);

        return back();
    }

    /**
     * Reenvio manual disparado pelo usuário — mesmo e-mail e mesmo conteúdo
     * do disparo automático na geração (ver ChargeNotifier), útil quando o
     * parceiro perdeu o e-mail original ou o endereço de notificação
     * cadastrado foi corrigido depois da cobrança já ter sido gerada.
     */
    public function resend(Charge $charge): RedirectResponse
    {
        $this->authorize('create', Charge::class);

        if ($charge->isAwaitingRelease()) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Boleto retido: confirme o envio antes de reenviar ao parceiro.']);

            return back();
        }

        $sent = $this->chargeNotifier->notifyPartner($charge);

        Inertia::flash('toast', $sent
            ? ['type' => 'success', 'message' => 'Cobrança reenviada para o e-mail do parceiro.']
            : ['type' => 'error', 'message' => 'Não foi possível reenviar a cobrança. Tente novamente.']);

        return back();
    }

    /**
     * "Confirmar boleto": envia ao Asaas um boleto mensal que ficou retido
     * pela regra de variação (ver ChargeHoldPolicy) e notifica a instituição.
     */
    public function release(Request $request, Charge $charge): RedirectResponse
    {
        $this->authorize('update', $charge);

        if (! $charge->isAwaitingRelease()) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Este boleto não está retido.']);

            return back();
        }

        if ((float) $charge->charged_value <= 0) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Boleto zerado não pode ser enviado ao Asaas — cancele a cobrança.']);

            return back();
        }

        try {
            $this->monthlyChargeGenerator->release($charge, $request->user()->id);
        } catch (AsaasApiException $exception) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $exception->getMessage()]);

            return back();
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Boleto confirmado e enviado ao Asaas.']);

        return back();
    }

    /**
     * Relatório em PDF da cobrança (o mesmo anexado ao e-mail do boleto).
     */
    public function report(Charge $charge, ChargeReportPdf $pdf): HttpResponse
    {
        $this->authorize('view', $charge);

        return response($pdf->render($charge), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$pdf->filename($charge).'"',
        ]);
    }

    /**
     * "Recalcular" um boleto retido depois de corrigir as matrículas da
     * turma: cancela o retido e fecha a competência de novo (ver
     * MonthlyChargeGenerator::recalculate()).
     */
    public function recalculate(Request $request, Charge $charge): RedirectResponse
    {
        $this->authorize('update', $charge);

        if (! $charge->isAwaitingRelease() || $charge->school_class_id !== null || $charge->type !== ChargeType::Monthly) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Só um boleto mensal retido pode ser recalculado.']);

            return back();
        }

        try {
            $result = $this->monthlyChargeGenerator->recalculate($charge, $request->user()->id);
        } catch (AsaasApiException|MonthlyChargeAlreadyClosedException $exception) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $exception->getMessage() ?: 'Não foi possível recalcular o boleto.']);

            return back();
        }

        if (! $result->charge) {
            Inertia::flash('toast', ['type' => 'success', 'message' => 'Boleto recalculado: não há nada a cobrar nesta competência, então nenhum boleto foi gerado.']);

            return to_route('charges.index');
        }

        Inertia::flash('toast', $result->charge->isAwaitingRelease()
            ? ['type' => 'error', 'message' => 'Boleto recalculado, mas continua retido. Confira o novo motivo.']
            : ['type' => 'success', 'message' => 'Boleto recalculado e enviado ao Asaas.']);

        return to_route('charges.edit', $result->charge);
    }

    /**
     * Modalidade "à vista" — cobrança nasce direto da matrícula, antes de
     * existir certificado. O certificado só passa a ser solicitável depois
     * que essa cobrança estiver paga (ver CertificateController::store()).
     */
    public function generateFromEnrollment(Request $request, Enrollment $enrollment): RedirectResponse
    {
        $this->authorize('create', Charge::class);

        $enrollment->load('schoolClass.course.partner', 'schoolClass.course.billingModality');

        $course = $enrollment->schoolClass->course;

        if ($course->billingModality->charge_type !== ChargeType::Single) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => 'A modalidade de cobrança deste curso não é "única" — configure em Catálogos ou feche a competência da turma.',
            ]);

            return back();
        }

        if ($enrollment->status !== EnrollmentStatus::Graduating) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => 'Só é possível gerar cobrança para matrículas com status Concluinte.',
            ]);

            return back();
        }

        $hasOpenCharge = Charge::query()
            ->where('enrollment_id', $enrollment->id)
            ->where('type', ChargeType::Single)
            ->where('asaas_status', '!=', ChargeAsaasStatus::Cancelled)
            ->exists();

        if ($hasOpenCharge) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Este aluno já tem uma cobrança gerada para esta matrícula.']);

            return back();
        }

        $partner = $course->partner;
        $baseValue = (float) $course->total_value;
        $percentage = (float) $course->certification_percentage;
        $chargedValue = round($baseValue * $percentage / 100, 2);
        $dueDate = now()->addDays((int) config('services.asaas.default_due_days'));

        try {
            $customerId = $this->customerResolver->resolve($partner);

            $payment = $this->asaas->createBoletoCharge(
                $customerId,
                $chargedValue,
                $dueDate,
                $description = AsaasDescription::single($course->id, $enrollment->school_class_id, 1, BillingCalculator::amountPerStudent(Money::toCents($course->total_value), $course->certification_percentage), Money::toCents((string) $chargedValue)),
                "enrollment:{$enrollment->id}",
            );
        } catch (AsaasApiException $exception) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $exception->getMessage()]);

            return back();
        }

        $charge = Charge::create([
            'partner_id' => $partner->id,
            'course_id' => $course->id,
            'school_class_id' => $enrollment->school_class_id,
            'enrollment_id' => $enrollment->id,
            'type' => ChargeType::Single,
            'base_value' => $baseValue,
            'applied_percentage' => $percentage,
            'charged_value' => $chargedValue,
            'due_date' => $dueDate,
            'asaas_charge_id' => $payment['id'],
            'boleto_url' => $payment['invoiceUrl'] ?? $payment['bankSlipUrl'] ?? null,
            'asaas_description' => $description,
            'asaas_status' => ChargeAsaasStatus::Pending,
            'created_by' => $request->user()->id,
        ]);

        // Valor cobrado deste aluno nesta cobrança (Fase 1).
        $charge->enrollments()->attach($enrollment->id, ['amount' => Money::fractionsToDecimal(Money::toCents($chargedValue) * Money::FRACTIONS_PER_CENT)]);

        $this->chargeNotifier->notifyPartner($charge);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Cobrança gerada no Asaas.']);

        return back();
    }

    /**
     * Modalidade "mensal" — calcula a parcela fixa do mês para a turma (ver
     * App\Services\Charges\MonthlyChargeGenerator). Além do fechamento manual
     * daqui, a mesma lógica é usada pelo fechamento automático mensal
     * (App\Console\Commands\CloseMonthlyCompetencies).
     */
    public function generateFromSchoolClass(GenerateMonthlyChargeRequest $request, SchoolClass $schoolClass): RedirectResponse
    {
        $this->authorize('create', Charge::class);

        $referenceMonth = Carbon::parse($request->validated('reference_month'));

        try {
            $charge = $this->monthlyChargeGenerator->generate($schoolClass, $referenceMonth, $request->user()->id);
        } catch (InvalidBillingModalityException) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => 'A modalidade de cobrança deste curso não é "mensal" — configure em Catálogos.',
            ]);

            return back();
        } catch (MonthlyChargeAlreadyClosedException $exception) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $this->alreadyClosedMessage($exception->existingCharge, $schoolClass, $referenceMonth)]);

            return back();
        } catch (MissingSchoolClassDurationException) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => 'Esta turma não tem duração (em meses) configurada — edite a turma antes de fechar a competência.',
            ]);

            return back();
        } catch (NoBillableEnrollmentsException) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Nenhuma matrícula ativa ou concluinte encontrada para esta turma.']);

            return back();
        } catch (AsaasApiException $exception) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $exception->getMessage()]);

            return back();
        }

        Inertia::flash('toast', $charge->isAwaitingRelease()
            ? ['type' => 'error', 'message' => 'Boleto da instituição calculado, mas RETIDO: confirme em Cobranças antes do envio.']
            : ['type' => 'success', 'message' => 'Boleto único da instituição gerado no Asaas.']);

        return back();
    }

    /**
     * Mensagem de competência já fechada, com o boleto que já existe: o
     * fechamento é por instituição, então o boleto pode ter sido gerado a
     * partir de outra turma ou pelo fechamento automático.
     */
    private function alreadyClosedMessage(?Charge $existingCharge, SchoolClass $schoolClass, Carbon $referenceMonth): string
    {
        $competence = $referenceMonth->format('m/Y');

        if (! $existingCharge) {
            return "A competência {$competence} já foi fechada para a instituição desta turma.";
        }

        $status = $existingCharge->isAwaitingRelease()
            ? 'retido, aguardando confirmação do Financeiro'
            : mb_strtolower($existingCharge->asaas_status->label());

        $details = [Money::format(Money::toCents((string) $existingCharge->charged_value)), $status];

        if ($existingCharge->due_date) {
            $details[] = 'vence '.$existingCharge->due_date->format('d/m/Y');
        }

        $classItem = $existingCharge->items()->where('school_class_id', $schoolClass->id)->first();

        $classPart = $classItem
            ? 'Esta turma entrou nele com '.Money::format(Money::toCents((string) $classItem->amount)).'.'
            : 'Esta turma não entrou nele.';

        return "A competência {$competence} já foi fechada para a instituição desta turma: boleto nº {$existingCharge->id} ("
            .implode(', ', $details).'), que vale para todas as turmas mensais da instituição. '
            .$classPart.' Veja em Cobranças.';
    }

    /**
     * Modalidade "à vista", em LOTE — várias matrículas concluintes
     * consolidadas em UMA única cobrança no Asaas (menos boletos pro
     * parceiro pagar). Tudo ou nada: é uma cobrança financeira única, então
     * se qualquer matrícula selecionada não for elegível a ação inteira é
     * rejeitada, em vez de gerar "pela metade".
     */
    public function generateBulk(GenerateBulkChargeRequest $request, SchoolClass $schoolClass): RedirectResponse
    {
        $this->authorize('create', Charge::class);

        $schoolClass->load('course.partner', 'course.billingModality');
        $course = $schoolClass->course;

        if ($course->billingModality->charge_type !== ChargeType::Single) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => 'A modalidade de cobrança deste curso não é "única" — configure em Catálogos ou feche a competência da turma.',
            ]);

            return back();
        }

        $enrollmentIds = $request->validated('enrollment_ids');

        $enrollments = Enrollment::query()
            ->with('student')
            ->whereIn('id', $enrollmentIds)
            ->where('school_class_id', $schoolClass->id)
            ->get();

        if ($enrollments->count() !== count($enrollmentIds)) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Uma ou mais matrículas selecionadas não pertencem a esta turma.']);

            return back();
        }

        $notGraduating = $enrollments->first(fn (Enrollment $enrollment) => $enrollment->status !== EnrollmentStatus::Graduating);

        if ($notGraduating) {
            Inertia::flash('toast', ['type' => 'error', 'message' => "{$notGraduating->student->full_name} não está com status Concluinte."]);

            return back();
        }

        $hasOpenCharge = Charge::query()
            ->where('type', ChargeType::Single)
            ->where('asaas_status', '!=', ChargeAsaasStatus::Cancelled)
            ->where(function ($query) use ($enrollmentIds): void {
                $query->whereIn('enrollment_id', $enrollmentIds)
                    ->orWhereHas('enrollments', fn ($query) => $query->whereIn('enrollments.id', $enrollmentIds));
            })
            ->exists();

        if ($hasOpenCharge) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Um ou mais alunos selecionados já têm cobrança gerada.']);

            return back();
        }

        $partner = $course->partner;
        $percentage = (float) $course->certification_percentage;
        $baseValue = round((float) $course->total_value * $enrollments->count(), 2);
        $chargedValue = round($baseValue * $percentage / 100, 2);
        $dueDate = now()->addDays((int) config('services.asaas.default_due_days'));

        try {
            $customerId = $this->customerResolver->resolve($partner);

            $payment = $this->asaas->createBoletoCharge(
                $customerId,
                $chargedValue,
                $dueDate,
                $description = AsaasDescription::single($course->id, $schoolClass->id, $enrollments->count(), BillingCalculator::amountPerStudent(Money::toCents($course->total_value), $course->certification_percentage), Money::toCents((string) $chargedValue)),
                'school-class:'.$schoolClass->id.':group:'.$enrollments->pluck('id')->sort()->implode('-'),
            );
        } catch (AsaasApiException $exception) {
            Inertia::flash('toast', ['type' => 'error', 'message' => $exception->getMessage()]);

            return back();
        }

        $charge = DB::transaction(function () use ($partner, $course, $schoolClass, $baseValue, $percentage, $chargedValue, $dueDate, $payment, $request, $enrollments, $description): Charge {
            $charge = Charge::create([
                'partner_id' => $partner->id,
                'course_id' => $course->id,
                'school_class_id' => $schoolClass->id,
                'type' => ChargeType::Single,
                'base_value' => $baseValue,
                'applied_percentage' => $percentage,
                'charged_value' => $chargedValue,
                'due_date' => $dueDate,
                'asaas_charge_id' => $payment['id'],
                'boleto_url' => $payment['invoiceUrl'] ?? $payment['bankSlipUrl'] ?? null,
                'asaas_description' => $description,
                'asaas_status' => ChargeAsaasStatus::Pending,
                'created_by' => $request->user()->id,
            ]);

            // Valor cobrado de cada aluno, repartido sem perder fração.
            $shares = Money::allocate(
                Money::toCents($chargedValue) * Money::FRACTIONS_PER_CENT,
                array_fill_keys($enrollments->pluck('id')->sort()->values()->all(), 1),
            );

            $charge->enrollments()->attach(array_map(
                fn (int $fractions) => ['amount' => Money::fractionsToDecimal($fractions)],
                $shares,
            ));

            return $charge;
        });

        $this->chargeNotifier->notifyPartner($charge);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Cobrança consolidada gerada no Asaas.']);

        return back();
    }
}
