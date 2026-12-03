<?php

namespace App\Enums;

enum EnrollmentStatusChangeSource: string
{
    case Manual = 'manual';
    case Backfill = 'backfill';
    case System = 'system';

    public function label(): string
    {
        return match ($this) {
            self::Manual => 'Manual',
            self::Backfill => 'Carga inicial',
            self::System => 'Sistema',
        };
    }
}
