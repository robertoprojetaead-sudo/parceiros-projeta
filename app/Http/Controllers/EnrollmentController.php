<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreEnrollmentRequest;
use App\Http\Requests\UpdateBulkEnrollmentStatusRequest;
use App\Http\Requests\UpdateEnrollmentRequest;
use App\Models\Enrollment;
use App\Models\SchoolClass;
use App\Models\Student;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

/**
 * Dossiê trata matrícula como aluno↔turma sem tela própria — é gerenciada
 * inline na página de edição do aluno, no mesmo espírito do CatalogSection.
 */
class EnrollmentController extends Controller
{
    public function __construct()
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

            Enrollment::create([
                'student_id' => $studentId,
                'school_class_id' => $data['school_class_id'],
                'enrollment_date' => $data['enrollment_date'],
                'payment_method' => $data['payment_method'] ?? null,
                'status' => $data['status'],
            ]);
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Matrícula cadastrada.']);

        return back();
    }

    public function update(UpdateEnrollmentRequest $request, Enrollment $enrollment): RedirectResponse
    {
        $enrollment->update($request->validated());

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

        Enrollment::query()
            ->whereIn('id', $enrollmentIds)
            ->update(['status' => $request->validated('status')]);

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
