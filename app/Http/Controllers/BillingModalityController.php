<?php

namespace App\Http\Controllers;

use App\Enums\ChargeType;
use App\Models\BillingModality;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Catálogo aberto — sem páginas próprias, gerenciado inline em catalogs/Index.
 * `charge_type` liga a modalidade a um dos dois comportamentos fixos de
 * cobrança (App\Enums\ChargeType) — exigido no cadastro/edição para que
 * nenhuma modalidade fique sem comportamento definido a partir da UI.
 */
class BillingModalityController extends Controller
{
    public function __construct()
    {
        $this->authorizeResource(BillingModality::class, 'billingModality');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique(BillingModality::class)],
            'charge_type' => ['required', Rule::enum(ChargeType::class)],
        ]);

        BillingModality::create($data);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Modalidade de cobrança cadastrada.']);

        return back();
    }

    public function update(Request $request, BillingModality $billingModality): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique(BillingModality::class)->ignore($billingModality->id)],
            'charge_type' => ['required', Rule::enum(ChargeType::class)],
        ]);

        $billingModality->update($data);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Modalidade de cobrança atualizada.']);

        return back();
    }

    public function destroy(BillingModality $billingModality): RedirectResponse
    {
        if ($billingModality->courses()->exists()) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => 'Não é possível excluir uma modalidade de cobrança em uso.',
            ]);

            return back();
        }

        $billingModality->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Modalidade de cobrança removida.']);

        return back();
    }
}
