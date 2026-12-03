<?php

namespace App\Mail;

use App\Models\Charge;
use App\Services\Reports\ChargeReportBuilder;
use App\Services\Reports\ChargeReportPdf;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Attachment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Notifica o parceiro sempre que uma cobrança é gerada — à vista (individual
 * ou em lote) ou mensal — porque a instituição é quem se comunica sobre a
 * cobrança, não o Asaas (ver AsaasClient::disableCustomerNotifications()).
 * Disparada por App\Services\Charges\ChargeNotifier.
 *
 * Fase 2: leva anexado o relatório em PDF da cobrança (por curso, turma e
 * aluno). No boleto mensal consolidado é também o relatório mensal da
 * instituição: um e-mail só por competência, com o boleto, o resumo por
 * turma no corpo e o PDF.
 */
class ChargeGeneratedMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public readonly Charge $charge) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->charge->items->isNotEmpty()
                ? "Boleto e relatório — {$this->charge->label()}"
                : "Nova cobrança — {$this->charge->label()}",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.charge-generated',
            with: [
                'charge' => $this->charge,
                'report' => app(ChargeReportBuilder::class)->build($this->charge),
            ],
        );
    }

    /**
     * @return array<int, Attachment>
     */
    public function attachments(): array
    {
        $pdf = app(ChargeReportPdf::class);

        return [
            Attachment::fromData(fn (): string => $pdf->render($this->charge), $pdf->filename($this->charge))
                ->withMime('application/pdf'),
        ];
    }
}
