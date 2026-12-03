<?php

namespace App\Enums;

enum ChargeItemMovementType: string
{
    case Entry = 'entry';
    case Exit = 'exit';

    public function label(): string
    {
        return match ($this) {
            self::Entry => 'Entrou',
            self::Exit => 'Saiu',
        };
    }
}
