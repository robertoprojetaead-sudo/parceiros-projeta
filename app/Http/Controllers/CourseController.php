<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreCourseRequest;
use App\Http\Requests\UpdateCourseRequest;
use App\Models\BillingModality;
use App\Models\Course;
use App\Models\CourseType;
use App\Models\Partner;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CourseController extends Controller
{
    public function __construct()
    {
        $this->authorizeResource(Course::class, 'course');
    }

    public function index(Request $request): Response
    {
        $search = $request->string('q')->trim()->toString();
        $partnerId = $request->integer('partner_id') ?: null;

        $courses = Course::query()
            ->with(['partner', 'courseType', 'billingModality'])
            ->withCount('schoolClasses')
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('name', 'like', "%{$search}%")
                        ->orWhere('coordinator_name', 'like', "%{$search}%");
                });
            })
            ->when($partnerId, fn ($query) => $query->where('partner_id', $partnerId))
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('courses/Index', [
            'courses' => $courses,
            'filters' => ['q' => $search, 'partner_id' => $partnerId],
            ...$this->formOptions(),
        ]);
    }

    public function store(StoreCourseRequest $request): RedirectResponse
    {
        $course = Course::create($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Curso cadastrado.']);
        Inertia::flash('created', ['type' => 'course', 'id' => $course->id, 'name' => $course->name]);

        return back();
    }

    public function update(UpdateCourseRequest $request, Course $course): RedirectResponse
    {
        $course->update($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Curso atualizado.']);

        return to_route('courses.index');
    }

    public function destroy(Course $course): RedirectResponse
    {
        if ($course->schoolClasses()->exists()) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => 'Não é possível excluir um curso com turmas cadastradas.',
            ]);

            return back();
        }

        $course->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Curso removido.']);

        return to_route('courses.index');
    }

    /**
     * @return array<string, mixed>
     */
    private function formOptions(): array
    {
        return [
            'partners' => Partner::query()->orderBy('name')->get(['id', 'name']),
            'courseTypes' => CourseType::query()->orderBy('name')->get(['id', 'name']),
            'billingModalities' => BillingModality::query()->orderBy('name')->get(['id', 'name']),
        ];
    }
}
