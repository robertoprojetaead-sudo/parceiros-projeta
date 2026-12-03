<?php

namespace App\Enums;

enum EnrollmentStatus: string
{
    case Active = 'active';
    case Graduating = 'graduating';
    case DroppedOut = 'dropped_out';
    case OnHold = 'on_hold';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Ativa',
            self::Graduating => 'Concluinte',
            self::DroppedOut => 'Evadida',
            self::OnHold => 'Trancada',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Active => 'success',
            self::Graduating => 'info',
            self::DroppedOut => 'neutral',
            self::OnHold => 'warning',
        };
    }
}
