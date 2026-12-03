<?php

namespace App\Http\Controllers;

use App\Enums\CertificateStatus;
use App\Enums\ChargeAsaasStatus;
use App\Enums\ChargeType;
use App\Http\Requests\StoreBulkCertificateRequest;
use App\Http\Requests\StoreCertificateRequest;
use App\Models\Certificate;
use App\Models\Charge;
use App\Models\Enrollment;
use App\Models\SchoolClass;
use App\Services\Billing\EnrollmentBalance;
use App\Services\Billing\Money;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CertificateController extends Controller
{
    public function __construct(private readonly EnrollmentBalance $balance)
    {
        $this->authorizeResource(Certificate::class, 'certificate');
    }

    public function index(Request $request): Response
    {
        $search = $request->string('q')->trim()->toString();
        $schoolClassId = $request->integer('school_class_id') ?: null;
        $status = $request->string('status')->trim()->toString();

        $certificates = Certificate::query()
            ->with('enrollment.student', 'enrollment.schoolClass.course.partner')
            ->when($search !== '', function ($query) use ($search): void {
                $query->whereHas('enrollment.student', function ($query) use ($search): void {
                    $query->where('full_name', 'like', "%{$search}%");
                });
            })
            ->when($schoolClassId, function ($query) use ($schoolClassId): void {
                $query->whereHas('enrollment', function ($query) use ($schoolClassId): void {
                    $query->where('school_class_id', $schoolClassId);
                });
            })
            ->when($status !== '', fn ($query) => $query->where('status', $status))
            ->orderByDesc('requested_at')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('certificates/Index', [
            'certificates' => $certificates,
            'filters' => ['q' => $search, 'school_class_id' => $schoolClassId, 'status' => $status !== '' ? $status : null],
            'schoolClasses' => SchoolClass::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('certificates/Create', [
            'enrollments' => $this->enrollmentOptions(),
        ]);
    }

    /**
     * Modalidade "à vista": o certificado só pode ser solicitado depois que a
     * cobrança gerada a partir da matrícula (ver ChargeController::generateFromEnrollment())
     * estiver paga. Modalidade mensal: o saldo do aluno precisa estar zerado
     * — parcelas e acerto final pagos (ver EnrollmentBalance).
     */
    public function store(StoreCertificateRequest $request): RedirectResponse
    {
        $enrollment = Enrollment::with('schoolClass.course.billingModality')
            ->findOrFail((int) $request->validated('enrollment_id'));

        $chargeType = $enrollment->schoolClass->course->billingModality->charge_type;
        $paidCharge = $chargeType === ChargeType::Single
            ? $this->paidSingleChargeFor($enrollment)
            : $this->paidUpMonthlyChargeFor($enrollment);

        if (! $paidCharge) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => $chargeType === ChargeType::Single
                    ? 'É necessário gerar e receber o pagamento da cobrança antes de solicitar o certificado.'
                    : sprintf(
                        'O aluno ainda tem saldo em aberto de %s (parcelas e acerto final). O certificado só sai com o valor integral pago.',
                        Money::format($this->balance->openBalanceCents($enrollment)),
                    ),
            ]);

            return back();
        }

        Certificate::create([
            'enrollment_id' => $enrollment->id,
            'charge_id' => $paidCharge->id,
            'status' => CertificateStatus::Requested,
            'requested_at' => now(),
            'requested_by' => $request->user()->id,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Certificado solicitado.']);

        return back();
    }

    /**
     * Melhor esforço por matrícula (diferente da geração de cobrança em
     * lote): cada uma é independente, então as inelegíveis são só puladas —
     * já tem certificado, ou ainda não tem cobrança paga (à vista da
     * matrícula, ou competência mensal mais recente da turma).
     */
    public function storeBulk(StoreBulkCertificateRequest $request): RedirectResponse
    {
        $this->authorize('create', Certificate::class);

        $enrollments = Enrollment::with('schoolClass.course.billingModality', 'certificate')
            ->whereIn('id', $request->validated('enrollment_ids'))
            ->get();

        $requested = 0;
        $skipped = 0;

        foreach ($enrollments as $enrollment) {
            if ($enrollment->certificate) {
                $skipped++;

                continue;
            }

            $chargeType = $enrollment->schoolClass->course->billingModality->charge_type;
            $paidCharge = $chargeType === ChargeType::Single
                ? $this->paidSingleChargeFor($enrollment)
                : $this->paidUpMonthlyChargeFor($enrollment);

            if (! $paidCharge) {
                $skipped++;

                continue;
            }

            Certificate::create([
                'enrollment_id' => $enrollment->id,
                'charge_id' => $paidCharge->id,
                'status' => CertificateStatus::Requested,
                'requested_at' => now(),
                'requested_by' => $request->user()->id,
            ]);

            $requested++;
        }

        if ($requested === 0) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => 'Nenhum certificado pôde ser solicitado — os selecionados já têm certificado ou aguardam pagamento da cobrança.',
            ]);

            return back();
        }

        $message = "{$requested} certificado(s) solicitado(s).";

        if ($skipped > 0) {
            $message .= " {$skipped} matrícula(s) ignorada(s) (já tinha certificado ou aguarda pagamento).";
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back();
    }

    /**
     * Cobrança "à vista" paga que libera o certificado desta matrícula —
     * conta tanto a cobrança individual (enrollment_id direto) quanto uma
     * cobrança em GRUPO (gerada em lote, ver Charge::enrollments()).
     */
    private function paidSingleChargeFor(Enrollment $enrollment): ?Charge
    {
        return Charge::query()
            ->where('type', ChargeType::Single)
            ->where('asaas_status', ChargeAsaasStatus::Paid)
            ->where(function ($query) use ($enrollment): void {
                $query->where('enrollment_id', $enrollment->id)
                    ->orWhereHas('enrollments', fn ($query) => $query->where('enrollments.id', $enrollment->id));
            })
            ->first();
    }

    /**
     * Modalidade mensal: só libera com o saldo do aluno zerado — todas as
     * parcelas e o acerto final pagos (ver EnrollmentBalance). Devolve a
     * cobrança paga mais recente do aluno, que fica vinculada ao certificado.
     */
    private function paidUpMonthlyChargeFor(Enrollment $enrollment): ?Charge
    {
        if (! $this->balance->isPaidUp($enrollment)) {
            return null;
        }

        return $this->balance->latestPaidCharge($enrollment);
    }

    public function edit(Certificate $certificate): Response
    {
        $certificate->load(
            'enrollment.student',
            'enrollment.schoolClass.course.partner',
            'enrollment.schoolClass.course.billingModality',
        );

        return Inertia::render('certificates/Edit', [
            'certificate' => $certificate,
            'hasCharge' => $certificate->charge()->exists(),
        ]);
    }

    public function issue(Certificate $certificate): RedirectResponse
    {
        $this->authorize('update', $certificate);

        if ($certificate->status !== CertificateStatus::Requested) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Só é possível emitir um certificado solicitado.']);

            return back();
        }

        $certificate->load('enrollment.student', 'enrollment.schoolClass.course');
        $course = $certificate->enrollment->schoolClass->course;

        $certificate->fill([
            'status' => CertificateStatus::Issued,
            'issued_at' => now(),
            'student_name_snapshot' => $certificate->enrollment->student->full_name,
            'course_name_snapshot' => $course->name,
            'workload_hours_snapshot' => $course->workload_hours,
            'coordinator_name_snapshot' => $course->coordinator_name,
        ]);

        $pdf = Pdf::loadView('certificates.pdf', ['certificate' => $certificate]);
        $path = "certificates/{$certificate->id}.pdf";
        Storage::disk('local')->put($path, $pdf->output());

        $certificate->file_path = $path;
        $certificate->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Certificado emitido.']);

        $schoolClass = $certificate->enrollment->schoolClass;

        if ($schoolClass->isReadyToComplete()) {
            Inertia::flash('classReadyToComplete', ['id' => $schoolClass->id, 'name' => $schoolClass->name]);
        }

        return back();
    }

    public function cancel(Certificate $certificate): RedirectResponse
    {
        $this->authorize('update', $certificate);

        if ($certificate->status === CertificateStatus::Cancelled) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Este certificado já está cancelado.']);

            return back();
        }

        $certificate->update(['status' => CertificateStatus::Cancelled]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Certificado cancelado.']);

        return back();
    }

    public function download(Certificate $certificate): StreamedResponse
    {
        $this->authorize('view', $certificate);

        abort_unless(
            $certificate->status === CertificateStatus::Issued && $certificate->file_path,
            404
        );

        return Storage::disk('local')->download($certificate->file_path);
    }

    public function destroy(Certificate $certificate): RedirectResponse
    {
        if ($certificate->charge()->exists()) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => 'Não é possível excluir um certificado com cobrança vinculada.',
            ]);

            return back();
        }

        if ($certificate->file_path) {
            Storage::disk('local')->delete($certificate->file_path);
        }

        $certificate->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Certificado removido.']);

        return to_route('certificates.index');
    }

    /**
     * @return Collection<int, Enrollment>
     */
    private function enrollmentOptions(): Collection
    {
        return Enrollment::query()
            ->whereDoesntHave('certificate')
            ->with('student:id,full_name', 'schoolClass:id,name')
            ->join('students', 'students.id', '=', 'enrollments.student_id')
            ->orderBy('students.full_name')
            ->select('enrollments.*')
            ->get();
    }
}
