<?php

namespace App\Http\Controllers;

use App\Http\Requests\StorePartnerRequest;
use App\Http\Requests\UpdatePartnerRequest;
use App\Models\Partner;
use App\Models\Segment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class PartnerController extends Controller
{
    public function __construct()
    {
        $this->authorizeResource(Partner::class, 'partner');
    }

    public function index(Request $request): Response
    {
        $search = $request->string('q')->trim()->toString();

        $partners = Partner::query()
            ->withCount('courses')
            ->with('segments')
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('name', 'like', "%{$search}%")
                        ->orWhere('company_name', 'like', "%{$search}%")
                        ->orWhere('cnpj', 'like', "%{$search}%");
                });
            })
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('partners/Index', [
            'partners' => $partners,
            'filters' => ['q' => $search],
            'segments' => Segment::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(StorePartnerRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $partner = Partner::create($data);
        $partner->segments()->sync($data['segment_ids'] ?? []);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Parceiro cadastrado.']);
        Inertia::flash('created', ['type' => 'partner', 'id' => $partner->id, 'name' => $partner->name]);

        return back();
    }

    public function update(UpdatePartnerRequest $request, Partner $partner): RedirectResponse
    {
        $data = $request->validated();
        $partner->update($data);
        $partner->segments()->sync($data['segment_ids'] ?? []);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Parceiro atualizado.']);

        return back();
    }

    public function destroy(Partner $partner): RedirectResponse
    {
        if ($partner->courses()->exists()) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => 'Não é possível excluir um parceiro com cursos cadastrados.',
            ]);

            return back();
        }

        $partner->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Parceiro removido.']);

        return to_route('partners.index');
    }
}
