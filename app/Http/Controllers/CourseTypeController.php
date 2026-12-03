<?php

namespace App\Http\Controllers;

use App\Models\CourseType;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Catálogo aberto — sem páginas próprias, gerenciado inline em catalogs/Index.
 */
class CourseTypeController extends Controller
{
    public function __construct()
    {
        $this->authorizeResource(CourseType::class, 'courseType');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique(CourseType::class)],
        ]);

        CourseType::create($data);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Tipo de curso cadastrado.']);

        return back();
    }

    public function update(Request $request, CourseType $courseType): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique(CourseType::class)->ignore($courseType->id)],
        ]);

        $courseType->update($data);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Tipo de curso atualizado.']);

        return back();
    }

    public function destroy(CourseType $courseType): RedirectResponse
    {
        if ($courseType->courses()->exists()) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => 'Não é possível excluir um tipo de curso em uso.',
            ]);

            return back();
        }

        $courseType->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Tipo de curso removido.']);

        return back();
    }
}
