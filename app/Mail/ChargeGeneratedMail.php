<?php

namespace App\Mail;

use App\Models\Charge;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Notifica o parceiro sempre que uma cobrança é gerada — à vista (individual
 * ou em lote) ou mensal — porque a instituição é quem se comunica sobre a
 * cobrança, não o Asaas (ver AsaasClient::disableCustomerNotifications()).
 * Disparada por App\Services\Charges\ChargeNotifier.
 */
class ChargeGeneratedMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public readonly Charge $charge) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "Nova cobrança — {$this->charge->course->name}",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.charge-generated',
            with: [
                'charge' => $this->charge,
            ],
        );
    }
}
