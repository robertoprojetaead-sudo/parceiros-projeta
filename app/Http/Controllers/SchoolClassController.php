<?php

namespace App\Http\Controllers;

use App\Enums\CertificateStatus;
use App\Enums\ChargeAsaasStatus;
use App\Enums\ChargeType;
use App\Enums\SchoolClassStatus;
use App\Http\Requests\StoreSchoolClassRequest;
use App\Http\Requests\UpdateSchoolClassRequest;
use App\Models\Charge;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Services\Billing\EnrollmentBalance;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SchoolClassController extends Controller
{
    public function __construct()
    {
        $this->authorizeResource(SchoolClass::class, 'schoolClass');
    }

    public function index(Request $request): Response
    {
        $search = $request->string('q')->trim()->toString();
        $courseId = $request->integer('course_id') ?: null;

        $schoolClasses = SchoolClass::query()
            ->with(['course.partner', 'course.billingModality'])
            ->withCount('enrollments')
            ->withCount([
                'enrollments as relevant_enrollments_count' => fn ($query) => $query->relevantForCompletion(),
                'enrollments as issued_enrollments_count' => fn ($query) => $query->relevantForCompletion()
                    ->whereHas('certificate', fn ($query) => $query->where('status', CertificateStatus::Issued)),
            ])
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('name', 'like', "%{$search}%")
                        ->orWhere('code', 'like', "%{$search}%");
                });
            })
            ->when($courseId, fn ($query) => $query->where('course_id', $courseId))
            ->orderByDesc('start_date')
            ->paginate(15)
            ->withQueryString()
            ->through(function (SchoolClass $schoolClass): SchoolClass {
                $schoolClass->ready_to_complete = $schoolClass->status !== SchoolClassStatus::Completed
                    && $schoolClass->relevant_enrollments_count > 0
                    && $schoolClass->relevant_enrollments_count === $schoolClass->issued_enrollments_count;

                return $schoolClass->makeHidden(['relevant_enrollments_count', 'issued_enrollments_count']);
            });

        return Inertia::render('school-classes/Index', [
            'schoolClasses' => $schoolClasses,
            'filters' => ['q' => $search, 'course_id' => $courseId],
            'courses' => Course::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function show(SchoolClass $schoolClass, EnrollmentBalance $balance): Response
    {
        $schoolClass->load([
            'course.partner',
            'course.billingModality',
            'charges',
            'enrollments.student',
            'enrollments.certificate',
            'enrollments.charges',
            'enrollments.groupCharges.enrollments.student',
        ]);

        $isMonthly = $schoolClass->course->billingModality->charge_type === ChargeType::Monthly;

        return Inertia::render('school-classes/Show', [
            'schoolClass' => $schoolClass,
            'readyToComplete' => $schoolClass->isReadyToComplete(),
            // Competências fechadas da INSTITUIÇÃO (o boleto mensal é único e
            // vale para todas as turmas dela), com a linha desta turma quando
            // ela entrou no boleto. Canceladas ficam de fora: não travam o
            // fechamento.
            'partnerMonthlyCharges' => $isMonthly
                ? Charge::query()
                    ->select(['id', 'partner_id', 'type', 'reference_month', 'asaas_status', 'charged_value', 'due_date', 'boleto_url', 'held_at', 'released_at', 'active_count'])
                    ->with(['items' => fn ($query) => $query->where('school_class_id', $schoolClass->id)])
                    ->where('partner_id', $schoolClass->course->partner_id)
                    ->where('type', ChargeType::Monthly)
                    ->whereNull('school_class_id')
                    ->where('asaas_status', '!=', ChargeAsaasStatus::Cancelled)
                    ->orderByDesc('reference_month')
                    ->get()
                : [],
            // Trava do certificado mensal: só quem tem o saldo zerado.
            'paidUpEnrollmentIds' => $isMonthly
                ? $schoolClass->enrollments
                    ->filter(fn (Enrollment $enrollment) => $balance->isPaidUp($enrollment))
                    ->pluck('id')->values()
                : [],
            'studentOptions' => Student::query()->orderBy('full_name')->get(['id', 'full_name']),
            'courses' => Course::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(StoreSchoolClassRequest $request): RedirectResponse
    {
        $schoolClass = SchoolClass::create($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Turma cadastrada.']);
        Inertia::flash('created', ['type' => 'school_class', 'id' => $schoolClass->id, 'name' => $schoolClass->name]);

        return back();
    }

    public function update(UpdateSchoolClassRequest $request, SchoolClass $schoolClass): RedirectResponse
    {
        $schoolClass->update($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Turma atualizada.']);

        return back();
    }

    /**
     * Encerra a turma manualmente — sempre por confirmação do usuário (ver
     * isReadyToComplete()), nunca automático, para não fechar uma turma que
     * o operacional ainda quer manter aberta.
     */
    public function complete(SchoolClass $schoolClass): RedirectResponse
    {
        $this->authorize('update', $schoolClass);

        if (! $schoolClass->isReadyToComplete()) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => 'Esta turma ainda não está pronta para ser encerrada — há matrículas sem certificado emitido.',
            ]);

            return back();
        }

        $schoolClass->update(['status' => SchoolClassStatus::Completed]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Turma encerrada.']);

        return back();
    }

    public function destroy(SchoolClass $schoolClass): RedirectResponse
    {
        if ($schoolClass->enrollments()->exists()) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => 'Não é possível excluir uma turma com matrículas cadastradas.',
            ]);

            return back();
        }

        $schoolClass->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Turma removida.']);

        return to_route('classes.index');
    }
}
