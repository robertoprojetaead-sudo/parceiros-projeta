<?php

namespace App\Services\Reports;

use App\Models\Charge;
use Barryvdh\DomPDF\Facade\Pdf;

/**
 * Relatório em PDF de uma cobrança (ver ChargeReportBuilder): anexado ao
 * e-mail do boleto e disponível para download na tela da cobrança.
 */
class ChargeReportPdf
{
    public function __construct(private readonly ChargeReportBuilder $builder) {}

    public function render(Charge $charge): string
    {
        return Pdf::loadView('reports.charge', ['report' => $this->builder->build($charge)])
            ->setPaper('a4', 'landscape')
            ->output();
    }

    public function filename(Charge $charge): string
    {
        $suffix = $charge->reference_month ? $charge->reference_month->format('Y-m') : (string) $charge->id;

        return "relatorio-cobranca-{$charge->id}-{$suffix}.pdf";
    }
}
