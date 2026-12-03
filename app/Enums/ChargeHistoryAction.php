<?php

namespace App\Enums;

enum ChargeHistoryAction: string
{
    case Edited = 'edited';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Edited => 'Editada',
            self::Cancelled => 'Cancelada',
        };
    }
}
