@php
    use App\Services\Billing\Money;
    $money = fn (?int $cents): string => $cents === null ? '—' : Money::format($cents);
@endphp
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <title>Relatório de cobranças</title>
    <style>
        @page { margin: 24px 28px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 8px; color: #252127; }
        h1 { font-size: 14px; margin: 0 0 4px; }
        .muted { color: #6b6470; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        th, td { padding: 3px 4px; border-bottom: 1px solid #e4e1e6; text-align: left; vertical-align: top; }
        th { background: #f3f1f4; }
        .num { text-align: right; white-space: nowrap; }
        .totals td { border: none; padding: 2px 14px 2px 0; }
    </style>
</head>
<body>
    <h1>Relatório de cobranças · {{ $tab === 'students' ? 'por aluno' : 'por turma' }}</h1>
    <div class="muted">
        {{ $filters === [] ? 'Sem filtros' : implode(' · ', $filters) }} · Gerado em {{ now()->format('d/m/Y H:i') }}
    </div>

    <table class="totals" style="width: auto;">
        <tr>
            <td class="muted">Cobranças</td><td>{{ $totals['charges'] }}</td>
            <td class="muted">Total</td><td>{{ $money($totals['amount_cents']) }}</td>
            <td class="muted">Pago</td><td>{{ $money($totals['paid_cents']) }}</td>
            <td class="muted">Em aberto</td><td>{{ $money($totals['open_cents']) }}</td>
            <td class="muted">Retidos</td><td>{{ $totals['held_count'] }}</td>
        </tr>
    </table>
    @if ($truncated)
        <p class="muted">A consulta atingiu o limite de cobranças: refine o filtro para ver tudo.</p>
    @endif

    <table>
        <thead>
            @if ($tab === 'students')
                <tr>
                    <th>Comp.</th><th>Instituição</th><th>Curso</th><th>Turma</th><th>Aluno</th>
                    <th class="num">Valor por aluno</th><th class="num">Esta cobrança</th><th class="num">Acerto</th>
                    <th class="num">Pago</th><th class="num">Saldo</th><th>Situação</th>
                </tr>
            @else
                <tr>
                    <th>Comp.</th><th>Instituição</th><th>Curso</th><th>Turma</th><th>Tipo</th><th class="num">Mês</th>
                    <th class="num">Valor por aluno</th><th class="num">Ativos</th><th class="num">Entr.</th><th class="num">Saídas</th>
                    <th class="num">Parcela</th><th class="num">Acerto</th><th class="num">Total</th><th>Situação</th>
                </tr>
            @endif
        </thead>
        <tbody>
            @forelse ($rows as $row)
                @if ($tab === 'students')
                    <tr>
                        <td>{{ $row['competence'] }}</td><td>{{ $row['partner'] }}</td><td>{{ $row['course'] }}</td>
                        <td>{{ $row['school_class'] }}</td><td>{{ $row['student'] }}</td>
                        <td class="num">{{ $money($row['per_student_cents']) }}</td><td class="num">{{ $money($row['amount_cents']) }}</td>
                        <td class="num">{{ $money($row['settlement_cents']) }}</td><td class="num">{{ $money($row['paid_cents']) }}</td>
                        <td class="num">{{ $money($row['balance_cents']) }}</td><td>{{ $row['status_label'] }}</td>
                    </tr>
                @else
                    <tr>
                        <td>{{ $row['competence'] }}</td><td>{{ $row['partner'] }}</td><td>{{ $row['course'] }}</td>
                        <td>{{ $row['school_class'] }}</td><td>{{ $row['type'] }}</td><td class="num">{{ $row['month'] ?? '—' }}</td>
                        <td class="num">{{ $money($row['per_student_cents']) }}</td><td class="num">{{ $row['active_count'] }}</td>
                        <td class="num">{{ $row['entries_count'] ?? '—' }}</td>
                        <td class="num">{{ $row['exits_count'] ?? '—' }}@if ($row['on_hold_exits_count']) ({{ $row['on_hold_exits_count'] }} tranc.)@endif</td>
                        <td class="num">{{ $money($row['installment_cents']) }}</td><td class="num">{{ $money($row['settlement_cents']) }}</td>
                        <td class="num">{{ $money($row['amount_cents']) }}</td><td>{{ $row['status_label'] }}</td>
                    </tr>
                @endif
            @empty
                <tr><td colspan="14" class="muted">Nenhuma cobrança encontrada para este filtro.</td></tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
