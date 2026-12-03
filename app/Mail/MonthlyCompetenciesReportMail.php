<?php

namespace App\Mail;

use Carbon\CarbonInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Relatório enviado ao Financeiro após o fechamento automático mensal
 * (App\Console\Commands\CloseMonthlyCompetencies) — é a rede de segurança
 * que substitui o clique manual: como ninguém confirma antes do envio ao
 * parceiro, alguém precisa poder auditar o que aconteceu logo depois.
 */
class MonthlyCompetenciesReportMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  array<int, array{partner: string, schoolClass: string, value: string}>  $closed
     * @param  array<int, array{partner: string, schoolClass: string}>  $skipped
     * @param  array<int, array{partner: string, schoolClass: string, reason: string}>  $failed
     * @param  array<int, array{partner: string, schoolClass: string, value: string, reason: string}>  $held
     */
    public function __construct(
        public readonly CarbonInterface $referenceMonth,
        public readonly array $closed,
        public readonly array $skipped,
        public readonly array $failed,
        public readonly array $held = [],
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Fechamento de competências — {$this->referenceMonth->format('m/Y')}",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.monthly-competencies-report',
            with: [
                'referenceMonth' => $this->referenceMonth,
                'closed' => $this->closed,
                'skipped' => $this->skipped,
                'failed' => $this->failed,
                'held' => $this->held,
                'chargesUrl' => route('charges.index'),
            ],
        );
    }
}
