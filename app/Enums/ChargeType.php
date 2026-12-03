<?php

namespace App\Enums;

enum ChargeType: string
{
    case Single = 'single';
    case Monthly = 'monthly';

    public function label(): string
    {
        return match ($this) {
            self::Single => 'Única',
            self::Monthly => 'Mensal',
        };
    }
}
