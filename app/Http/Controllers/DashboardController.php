<?php

namespace App\Http\Controllers;

use App\Enums\CertificateStatus;
use App\Enums\ChargeAsaasStatus;
use App\Enums\PartnerStatus;
use App\Enums\SchoolClassStatus;
use App\Models\BillingModality;
use App\Models\Certificate;
use App\Models\Charge;
use App\Models\Course;
use App\Models\CourseType;
use App\Models\Partner;
use App\Models\SchoolClass;
use App\Models\Segment;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    /**
     * Quantas turmas/parceiros ativos a dashboard mostra de cada vez — o
     * resto fica a um clique de distância nas páginas de listagem completas.
     */
    private const QUICK_ACCESS_LIMIT = 8;

    public function index(): Response
    {
        return Inertia::render('Dashboard', [
            'stats' => [
                'certificatesIssuedThisMonth' => Certificate::query()
                    ->where('status', CertificateStatus::Issued)
                    ->whereMonth('issued_at', now()->month)
                    ->whereYear('issued_at', now()->year)
                    ->count(),
                'pendingCharges' => [
                    'count' => Charge::query()->where('asaas_status', ChargeAsaasStatus::Pending)->count(),
                    'total' => (float) Charge::query()->where('asaas_status', ChargeAsaasStatus::Pending)->sum('charged_value'),
                ],
                'overdueChargesCount' => Charge::query()->where('asaas_status', ChargeAsaasStatus::Overdue)->count(),
                'activePartnersCount' => Partner::query()->where('status', PartnerStatus::Active)->count(),
                'activeSchoolClassesCount' => SchoolClass::query()->where('status', SchoolClassStatus::InProgress)->count(),
            ],
            // Faixa vermelha "Alerta: confirmar boleto" — boletos mensais
            // retidos pela regra de variação, ainda não enviados ao Asaas.
            'heldCharges' => Charge::query()->awaitingRelease()->with('partner:id,name')->orderBy('held_at')->get(),
            'activeSchoolClasses' => SchoolClass::query()
                ->with('course.partner')
                ->withCount('enrollments')
                ->where('status', SchoolClassStatus::InProgress)
                ->orderByDesc('updated_at')
                ->orderByDesc('id')
                ->limit(self::QUICK_ACCESS_LIMIT)
                ->get(),
            'activePartners' => Partner::query()
                ->withCount('courses')
                ->with('segments')
                ->where('status', PartnerStatus::Active)
                ->orderByDesc('updated_at')
                ->orderByDesc('id')
                ->limit(self::QUICK_ACCESS_LIMIT)
                ->get(),
            'courses' => Course::query()
                ->with('partner:id,name')
                ->orderBy('name')
                ->get(['id', 'name', 'partner_id']),

            // Dados de apoio para o assistente de cadastro rápido — listas
            // completas (não os recortes acima, que só mostram os 8 mais
            // recentes) e as opções de referência que Curso/Turma precisam
            // para o modo "novo" de cada etapa.
            'partnerOptions' => Partner::query()
                ->where('status', PartnerStatus::Active)
                ->orderBy('name')
                ->get(['id', 'name']),
            'schoolClassOptions' => SchoolClass::query()
                ->orderBy('name')
                ->get(['id', 'name', 'course_id']),
            'courseTypes' => CourseType::query()->orderBy('name')->get(['id', 'name']),
            'billingModalities' => BillingModality::query()->orderBy('name')->get(['id', 'name']),
            'segments' => Segment::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }
}
