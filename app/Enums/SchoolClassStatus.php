<?php

namespace App\Enums;

enum SchoolClassStatus: string
{
    case Planned = 'planned';
    case InProgress = 'in_progress';
    case Completed = 'completed';

    public function label(): string
    {
        return match ($this) {
            self::Planned => 'Planejada',
            self::InProgress => 'Em andamento',
            self::Completed => 'Concluída',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Planned => 'neutral',
            self::InProgress => 'info',
            self::Completed => 'success',
        };
    }
}
