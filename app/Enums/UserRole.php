<?php

namespace App\Enums;

enum UserRole: string
{
    case Administrador = 'Administrador';
    case Operacional = 'Operacional';
    case Financeiro = 'Financeiro';
    case Consulta = 'Consulta';
}
