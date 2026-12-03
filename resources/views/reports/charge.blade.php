@php
    use App\Services\Billing\Money;
    $money = fn (int $cents): string => Money::format($cents);
@endphp
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <title>Relatório da cobrança {{ $report['charge_id'] }}</title>
    <style>
        @page { margin: 28px 32px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 9px; color: #252127; }
        h1 { font-size: 16px; margin: 0 0 4px; }
        h2 { font-size: 12px; margin: 18px 0 6px; padding-bottom: 3px; border-bottom: 1px solid #252127; }
        h3 { font-size: 10px; margin: 12px 0 4px; }
        .muted { color: #6b6470; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 3px 5px; border-bottom: 1px solid #e4e1e6; text-align: left; vertical-align: top; }
        th { background: #f3f1f4; font-weight: bold; }
        .num { text-align: right; white-space: nowrap; }
        .summary td { border: none; padding: 2px 12px 2px 0; }
        .summary .label { color: #6b6470; }
        .total td { font-weight: bold; border-top: 1px solid #252127; }
        .exit td { color: #6b6470; }
        .tag { font-size: 8px; padding: 1px 4px; border: 1px solid #c9c3cc; border-radius: 3px; }
        .note { margin-top: 14px; font-size: 8px; color: #6b6470; }
    </style>
</head>
<body>
    <h1>Relatório da cobrança de certificação</h1>
    <div class="muted">
        {{ $report['partner'] }} · CNPJ {{ $report['partner_document'] }}
        @if ($report['reference_month']) · Competência {{ $report['reference_month'] }} @endif
    </div>

    <table class="summary" style="width: auto; margin-top: 10px;">
        <tr>
            <td class="label">Cobrança</td><td>#{{ $report['charge_id'] }}</td>
            <td class="label">Vencimento</td><td>{{ $report['due_date'] ?? '—' }}</td>
            <td class="label">Situação</td><td>{{ $report['status'] }}</td>
        </tr>
        <tr>
            <td class="label">Parcelas</td><td>{{ $money($report['installment_cents']) }}</td>
            <td class="label">Acerto final</td><td>{{ $money($report['settlement_cents']) }}</td>
            <td class="label">Total do boleto</td><td><strong>{{ $money($report['total_cents']) }}</strong></td>
        </tr>
    </table>
    @if ($report['boleto_url'])
        <div style="margin-top: 4px;">Boleto: {{ $report['boleto_url'] }}</div>
    @endif

    <h2>Resumo por curso e turma</h2>
    <table>
        <thead>
            <tr>
                <th>Curso</th>
                <th>Turma</th>
                <th class="num">Mês</th>
                <th class="num">Valor do curso</th>
                <th class="num">%</th>
                <th class="num">Valor por aluno</th>
                <th class="num">Ativos</th>
                <th class="num">Entradas</th>
                <th class="num">Saídas</th>
                <th class="num">Parcela</th>
                <th class="num">Acerto</th>
                <th class="num">Total</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($report['courses'] as $course)
                @foreach ($course['classes'] as $class)
                    <tr>
                        <td>{{ $course['course'] }}</td>
                        <td>{{ $class['school_class'] }}</td>
                        <td class="num">
                            @if ($class['month_index']){{ $class['month_index'] }}/{{ $class['duration_months'] }}@else — @endif
                        </td>
                        <td class="num">{{ $money($class['course_value_cents']) }}</td>
                        <td class="num">{{ number_format((float) $class['percentage'], 2, ',', '.') }}</td>
                        <td class="num">{{ $money($class['per_student_cents']) }}</td>
                        <td class="num">{{ $class['active_count'] }}</td>
                        <td class="num">{{ $class['entries_count'] ?? '—' }}</td>
                        <td class="num">
                            {{ $class['exits_count'] ?? '—' }}
                            @if ($class['on_hold_exits_count'])
                                <br><span class="muted">{{ $class['on_hold_exits_count'] }} trancado(s)</span>
                            @endif
                        </td>
                        <td class="num">{{ $money($class['installment_cents']) }}</td>
                        <td class="num">{{ $money($class['settlement_cents']) }}</td>
                        <td class="num">{{ $money($class['amount_cents']) }}</td>
                    </tr>
                @endforeach
            @endforeach
            <tr class="total">
                <td colspan="9">Total</td>
                <td class="num">{{ $money($report['installment_cents']) }}</td>
                <td class="num">{{ $money($report['settlement_cents']) }}</td>
                <td class="num">{{ $money($report['total_cents']) }}</td>
            </tr>
        </tbody>
    </table>

    @foreach ($report['courses'] as $course)
        @foreach ($course['classes'] as $class)
            <h3>{{ $course['course'] }} · {{ $class['school_class'] }}
                @if ($class['is_final']) <span class="tag">último mês: acerto final</span> @endif
            </h3>
            <table>
                <thead>
                    <tr>
                        <th>Aluno</th>
                        <th>Status no fechamento</th>
                        <th>No mês</th>
                        <th class="num">Valor por aluno</th>
                        <th class="num">Esta cobrança</th>
                        <th class="num">Acerto</th>
                        <th class="num">Cobrado até aqui</th>
                        <th class="num">Pago</th>
                        <th class="num">Saldo</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($class['students'] as $student)
                        <tr class="{{ $student['movement'] === 'Saiu' ? 'exit' : '' }}">
                            <td>{{ $student['name'] }}</td>
                            <td>{{ $student['status'] }}</td>
                            <td>{{ $student['movement'] ?? '—' }}</td>
                            <td class="num">{{ $money($class['per_student_cents']) }}</td>
                            <td class="num">{{ $money($student['amount_cents']) }}</td>
                            <td class="num">{{ $money($student['settlement_cents']) }}</td>
                            <td class="num">{{ $money($student['billed_cents']) }}</td>
                            <td class="num">{{ $money($student['paid_cents']) }}</td>
                            <td class="num">{{ $money($student['balance_cents']) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="muted">Sem alunos registrados nesta cobrança.</td></tr>
                    @endforelse
                </tbody>
            </table>
        @endforeach
    @endforeach

    @if (count($report['students']) > 0)
        <h2>Por aluno</h2>
        <table>
            <thead>
                <tr>
                    <th>Aluno</th>
                    <th>Cursos</th>
                    <th class="num">Esta cobrança</th>
                    <th class="num">Saldo</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($report['students'] as $student)
                    <tr>
                        <td>{{ $student['name'] }}</td>
                        <td>{{ implode(', ', $student['courses']) }}</td>
                        <td class="num">{{ $money($student['amount_cents']) }}</td>
                        <td class="num">{{ $money($student['balance_cents']) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <div class="note">
        Valor por aluno = valor do curso × percentual. Parcela = valor por aluno ÷ duração × alunos ativos no fechamento.
        Acerto final (último mês da turma) = valor por aluno − o que já foi cobrado do aluno.
        Saldo = valor por aluno − valor pago. Ativos no fechamento = alunos com status Ativa ou Concluinte no último dia da competência;
        trancados e evadidos saem da cobrança a partir do mês em que mudam de status.
        @unless ($report['has_movements'])
            Esta cobrança é anterior ao registro de entradas e saídas por aluno: os alunos que saíram no mês não aparecem na lista.
        @endunless
        Gerado em {{ $report['generated_at'] }}.
    </div>
</body>
</html>
