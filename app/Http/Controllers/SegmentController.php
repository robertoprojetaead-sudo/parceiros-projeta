<?php

namespace App\Http\Controllers;

use App\Models\Segment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Catálogo aberto — sem página própria, gerenciado inline em catalogs/Index
 * e também via cadastro rápido no seletor de segmentos do parceiro (ver
 * SegmentPicker.vue), daí o flash `created` também disparado aqui.
 */
class SegmentController extends Controller
{
    public function __construct()
    {
        $this->authorizeResource(Segment::class, 'segment');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique(Segment::class)],
        ]);

        $segment = Segment::create($data);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Segmento cadastrado.']);
        Inertia::flash('created', ['type' => 'segment', 'id' => $segment->id, 'name' => $segment->name]);

        return back();
    }

    public function update(Request $request, Segment $segment): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique(Segment::class)->ignore($segment->id)],
        ]);

        $segment->update($data);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Segmento atualizado.']);

        return back();
    }

    public function destroy(Segment $segment): RedirectResponse
    {
        if ($segment->partners()->exists()) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => 'Não é possível excluir um segmento em uso por parceiros.',
            ]);

            return back();
        }

        $segment->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Segmento removido.']);

        return back();
    }
}
