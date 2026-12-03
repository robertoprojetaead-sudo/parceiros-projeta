<?php

namespace App\Http\Controllers;

use App\Http\Requests\ReportFilterRequest;
use App\Models\Charge;
use App\Models\Course;
use App\Models\Partner;
use App\Services\Reports\ReportCsvExporter;
use App\Services\Reports\ReportQuery;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Pagination\LengthAwarePaginator;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Página de Relatórios (Fase 2): cobranças por turma ou por aluno, com
 * filtro por instituição, curso, competência e situação, e exportação em
 * CSV e PDF do que está filtrado. Mesma permissão de Cobranças (leitura).
 */
class ReportController extends Controller
{
    private const PER_PAGE = 25;

    public function __construct(private readonly ReportQuery $reports) {}

    public function index(ReportFilterRequest $request): Response
    {
        $this->authorize('viewAny', Charge::class);

        $filters = $request->filters();
        $tab = $request->tab();
        $charges = $this->reports->charges($filters);
        $classRows = $this->reports->classRows($filters, $charges);
        $rows = $tab === 'students' ? $this->reports->studentRows($filters, $charges) : $classRows;
        $page = max(1, $request->integer('page', 1));

        return Inertia::render('reports/Index', [
            'filters' => [...$filters, 'tab' => $tab],
            'rows' => new LengthAwarePaginator(
                $rows->forPage($page, self::PER_PAGE)->values(),
                $rows->count(),
                self::PER_PAGE,
                $page,
                ['path' => $request->url(), 'query' => $request->query()],
            ),
            'totals' => $this->reports->totals($classRows),
            'truncated' => $charges->count() >= ReportQuery::MAX_CHARGES,
            'partners' => Partner::query()->orderBy('name')->get(['id', 'name']),
            'courses' => Course::query()->orderBy('name')->get(['id', 'name', 'partner_id']),
        ]);
    }

    public function export(ReportFilterRequest $request, ReportCsvExporter $csv): HttpResponse
    {
        $this->authorize('viewAny', Charge::class);

        $filters = $request->filters();
        $tab = $request->tab();
        $charges = $this->reports->charges($filters);
        $classRows = $this->reports->classRows($filters, $charges);
        $rows = $tab === 'students' ? $this->reports->studentRows($filters, $charges) : $classRows;
        $basename = 'relatorio-'.($tab === 'students' ? 'alunos' : 'turmas').'-'.now()->format('Y-m-d');

        if ($request->validated('format') === 'pdf') {
            $pdf = Pdf::loadView('reports.listing', [
                'tab' => $tab,
                'rows' => $rows,
                'totals' => $this->reports->totals($classRows),
                'filters' => $this->describeFilters($filters),
                'truncated' => $charges->count() >= ReportQuery::MAX_CHARGES,
            ])->setPaper('a4', 'landscape');

            return $pdf->download("{$basename}.pdf");
        }

        $handle = $csv->write($tab, $rows);

        return response()->streamDownload(function () use ($handle): void {
            fpassthru($handle);
            fclose($handle);
        }, "{$basename}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @param  array{partner_id: int|null, course_id: int|null, from: string|null, to: string|null, status: string|null}  $filters
     * @return list<string>
     */
    private function describeFilters(array $filters): array
    {
        return array_values(array_filter([
            $filters['partner_id'] ? 'Instituição: '.Partner::query()->whereKey($filters['partner_id'])->value('name') : null,
            $filters['course_id'] ? 'Curso: '.Course::query()->whereKey($filters['course_id'])->value('name') : null,
            $filters['from'] ? 'De: '.$filters['from'] : null,
            $filters['to'] ? 'Até: '.$filters['to'] : null,
            $filters['status'] ? 'Situação: '.['paid' => 'Paga', 'open' => 'Em aberto', 'held' => 'Retido'][$filters['status']] : null,
        ]));
    }
}
