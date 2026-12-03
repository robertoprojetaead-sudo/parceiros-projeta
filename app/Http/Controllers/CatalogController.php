<?php

namespace App\Http\Controllers;

use App\Models\BillingModality;
use App\Models\CourseType;
use App\Models\Segment;
use Illuminate\Auth\Access\AuthorizationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Dossiê trata "Cursos / tipos / modalidades" como uma única linha de RBAC —
 * os catálogos abertos vivem numa única página de leitura, gerenciados
 * inline via CourseTypeController/BillingModalityController/SegmentController.
 */
class CatalogController extends Controller
{
    /**
     * @throws AuthorizationException
     */
    public function index(): Response
    {
        $this->authorize('viewAny', CourseType::class);

        return Inertia::render('catalogs/Index', [
            'courseTypes' => CourseType::withCount('courses')->orderBy('name')->get(),
            'billingModalities' => BillingModality::withCount('courses')->orderBy('name')->get(),
            'segments' => Segment::withCount('partners')->orderBy('name')->get(),
        ]);
    }
}
