<?php

namespace App\Enums;

enum CertificateStatus: string
{
    case Requested = 'requested';
    case Issued = 'issued';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Requested => 'Solicitado',
            self::Issued => 'Emitido',
            self::Cancelled => 'Cancelado',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Requested => 'neutral',
            self::Issued => 'success',
            self::Cancelled => 'neutral',
        };
    }
}
