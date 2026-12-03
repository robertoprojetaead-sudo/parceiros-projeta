<?php

namespace App\Http\Controllers;

use App\Enums\EnrollmentStatus;
use App\Http\Requests\StoreEnrollmentRequest;
use App\Http\Requests\UpdateBulkEnrollmentStatusRequest;
use App\Http\Requests\UpdateEnrollmentRequest;
use App\Models\Enrollment;
use App\Models\SchoolClass;
use App\Models\Student;
use App\Services\Billing\EnrollmentStatusChanger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

/**
 * Dossiê trata matrícula como aluno↔turma sem tela própria — é gerenciada
 * inline na página de edição do aluno, no mesmo espírito do CatalogSection.
 */
class EnrollmentController extends Controller
{
    public function __construct(private readonly EnrollmentStatusChanger $statusChanger)
    {
        $this->authorizeResource(Enrollment::class, 'enrollment');
    }

    public function store(StoreEnrollmentRequest $request): RedirectResponse
    {
        DB::transaction(function () use ($request): void {
            $data = $request->validated();

            $studentId = $request->boolean('new_student')
                ? Student::create($data)->id
                : $data['student_id'];

            $enrollment = Enrollment::create([
                'student_id' => $studentId,
                'school_class_id' => $data['school_class_id'],
                'enrollment_date' => $data['enrollment_date'],
                'payment_method' => $data['payment_method'] ?? null,
                'status' => $data['status'],
            ]);

            $this->statusChanger->recordInitial($enrollment, $request->user()->id);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Matrícula cadastrada.']);

        return back();
    }

    /**
     * Mudança de status passa pelo EnrollmentStatusChanger, que grava o
     * histórico com a data efetiva (padrão: hoje) e o motivo.
     */
    public function update(UpdateEnrollmentRequest $request, Enrollment $enrollment): RedirectResponse
    {
        $data = $request->validated();

        DB::transaction(function () use ($request, $enrollment, $data): void {
            $dateChanged = $enrollment->enrollment_date->toDateString() !== Carbon::parse($data['enrollment_date'])->toDateString();

            $enrollment->update(Arr::except($data, ['status', 'status_effective_date', 'status_reason']));

            if ($dateChanged) {
                $this->statusChanger->syncInitialDate($enrollment);
            }

            $this->statusChanger->change(
                $enrollment,
                EnrollmentStatus::from($data['status']),
                Carbon::parse($data['status_effective_date'] ?? now()),
                $request->user()->id,
                $data['status_reason'] ?? null,
            );
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Matrícula atualizada.']);

        return back();
    }

    /**
     * Ação em massa da listagem de alunos da turma — muda o status de várias
     * matrículas de uma vez (ex.: marcar vários alunos como Concluinte após
     * o fim das aulas). Ao contrário das cobranças/certificados em lote, não
     * há restrição de elegibilidade: qualquer matrícula pode ter o status
     * trocado, então só valida que todas pertencem à turma informada.
     */
    public function updateStatusBulk(UpdateBulkEnrollmentStatusRequest $request, SchoolClass $schoolClass): RedirectResponse
    {
        $this->authorize('update', Enrollment::class);

        $enrollmentIds = $request->validated('enrollment_ids');

        $belongsToClass = Enrollment::query()
            ->whereIn('id', $enrollmentIds)
            ->where('school_class_id', $schoolClass->id)
            ->count();

        if ($belongsToClass !== count($enrollmentIds)) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Uma ou mais matrículas selecionadas não pertencem a esta turma.']);

            return back();
        }

        $newStatus = EnrollmentStatus::from($request->validated('status'));
        $effectiveDate = Carbon::parse($request->validated('status_effective_date') ?? now());

        DB::transaction(function () use ($enrollmentIds, $newStatus, $effectiveDate, $request): void {
            Enrollment::query()
                ->whereIn('id', $enrollmentIds)
                ->get()
                ->each(fn (Enrollment $enrollment) => $this->statusChanger->change(
                    $enrollment,
                    $newStatus,
                    $effectiveDate,
                    $request->user()->id,
                    $request->validated('status_reason'),
                ));
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => count($enrollmentIds).' matrícula(s) atualizada(s).']);

        return back();
    }

    public function destroy(Enrollment $enrollment): RedirectResponse
    {
        if ($enrollment->certificate()->exists()) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => 'Não é possível excluir uma matrícula com certificado vinculado.',
            ]);

            return back();
        }

        $enrollment->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Matrícula removida.']);

        return back();
    }
}
