<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreStudentRequest;
use App\Http\Requests\UpdateStudentRequest;
use App\Models\SchoolClass;
use App\Models\Student;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class StudentController extends Controller
{
    public function __construct()
    {
        $this->authorizeResource(Student::class, 'student');
    }

    public function index(Request $request): Response
    {
        $search = $request->string('q')->trim()->toString();

        $students = Student::query()
            ->withCount('enrollments')
            ->with(['enrollments' => function ($query): void {
                $query->with('schoolClass.course.partner')->orderByDesc('enrollment_date');
            }])
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('full_name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                });
            })
            ->orderBy('full_name')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('students/Index', [
            'students' => $students,
            'filters' => ['q' => $search],
            'schoolClasses' => SchoolClass::query()
                ->with('course.partner')
                ->orderBy('name')
                ->get(['id', 'name', 'course_id']),
        ]);
    }

    public function store(StoreStudentRequest $request): RedirectResponse
    {
        $student = Student::create($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Aluno cadastrado.']);
        Inertia::flash('created', ['type' => 'student', 'id' => $student->id, 'name' => $student->full_name]);

        return back();
    }

    public function update(UpdateStudentRequest $request, Student $student): RedirectResponse
    {
        $student->update($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Aluno atualizado.']);

        return to_route('students.index');
    }

    public function destroy(Student $student): RedirectResponse
    {
        if ($student->enrollments()->exists()) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => 'Não é possível excluir um aluno com matrículas cadastradas.',
            ]);

            return back();
        }

        $student->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Aluno removido.']);

        return to_route('students.index');
    }
}
