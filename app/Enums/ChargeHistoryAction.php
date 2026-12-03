<?php

namespace App\Enums;

enum ChargeHistoryAction: string
{
    case Edited = 'edited';
    case Cancelled = 'cancelled';
    case Recalculated = 'recalculated';

    public function label(): string
    {
        return match ($this) {
            self::Edited => 'Editada',
            self::Cancelled => 'Cancelada',
            self::Recalculated => 'Recalculada',
        };
    }
}
