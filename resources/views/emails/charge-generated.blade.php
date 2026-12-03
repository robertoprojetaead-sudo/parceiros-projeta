<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Nova cobrança — {{ $charge->label() }}</title>
</head>
<body style="margin:0; padding:0; background-color:#F6F5F6; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color:#F6F5F6; padding:32px 16px;">
        <tr>
            <td align="center">
                <table role="presentation" width="600" cellpadding="0" cellspacing="0" style="max-width:600px; width:100%; background-color:#FFFFFF; border-radius:12px; overflow:hidden; border:1px solid #EBE9EC;">
                    <tr>
                        <td align="center" style="padding:32px 32px 16px;">
                            <img src="{{ asset('apple-touch-icon.png') }}" width="56" height="56" alt="{{ config('app.name') }}" style="display:block; border-radius:12px;">
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:8px 32px 0;">
                            <h1 style="margin:0 0 16px; font-size:20px; line-height:28px; color:#252127; text-align:center;">
                                Nova cobrança gerada
                            </h1>
                            <p style="margin:0 0 24px; font-size:15px; line-height:24px; color:#4F4653; text-align:center;">
                                @if ($charge->course && ! $charge->items->count())
                                    Olá, {{ $charge->partner->name }}. Uma nova cobrança referente ao curso
                                    <strong>{{ $charge->course->name }}</strong>
                                    @if ($charge->schoolClass)
                                        (turma {{ $charge->schoolClass->name }})
                                    @endif
                                    foi gerada.
                                @else
                                    Olá, {{ $charge->partner->name }}. A cobrança de certificação da
                                    <strong>{{ $charge->label() }}</strong>
                                    foi gerada, somando {{ $charge->items->count() }} turma(s).
                                @endif
                            </p>
                        </td>
                    </tr>

                    <tr>
                        <td style="padding:8px 32px 0;">
                            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse; font-size:14px;">
                                <tr>
                                    <td style="padding:8px 0; border-bottom:1px solid #EBE9EC; color:#887B8E;">Valor</td>
                                    <td style="padding:8px 0; border-bottom:1px solid #EBE9EC; color:#252127; text-align:right; font-weight:600;">
                                        R$ {{ number_format((float) $charge->charged_value, 2, ',', '.') }}
                                    </td>
                                </tr>
                                <tr>
                                    <td style="padding:8px 0; border-bottom:1px solid #EBE9EC; color:#887B8E;">Vencimento</td>
                                    <td style="padding:8px 0; border-bottom:1px solid #EBE9EC; color:#252127; text-align:right;">
                                        {{ $charge->due_date?->format('d/m/Y') }}
                                    </td>
                                </tr>
                                @if ($charge->reference_month)
                                    <tr>
                                        <td style="padding:8px 0; border-bottom:1px solid #EBE9EC; color:#887B8E;">Competência</td>
                                        <td style="padding:8px 0; border-bottom:1px solid #EBE9EC; color:#252127; text-align:right;">
                                            {{ $charge->reference_month->format('m/Y') }}
                                        </td>
                                    </tr>
                                @endif
                            </table>
                        </td>
                    </tr>

                    @if ($charge->items->isNotEmpty())
                        <tr>
                            <td style="padding:24px 32px 0;">
                                <p style="margin:0 0 8px; font-size:14px; font-weight:600; color:#252127;">Resumo por turma</p>
                                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse; font-size:13px;">
                                    <tr>
                                        <td style="padding:6px 0; border-bottom:1px solid #EBE9EC; color:#887B8E;">Curso / turma</td>
                                        <td style="padding:6px 0; border-bottom:1px solid #EBE9EC; color:#887B8E; text-align:right;">Ativos</td>
                                        <td style="padding:6px 0; border-bottom:1px solid #EBE9EC; color:#887B8E; text-align:right;">Entr. / saídas</td>
                                        <td style="padding:6px 0; border-bottom:1px solid #EBE9EC; color:#887B8E; text-align:right;">Valor</td>
                                    </tr>
                                    @foreach ($report['courses'] as $course)
                                        @foreach ($course['classes'] as $class)
                                            <tr>
                                                <td style="padding:6px 8px 6px 0; border-bottom:1px solid #EBE9EC; color:#252127;">
                                                    {{ $course['course'] }}<br>
                                                    <span style="color:#887B8E;">{{ $class['school_class'] }}@if ($class['month_index']) · mês {{ $class['month_index'] }}/{{ $class['duration_months'] }}@endif</span>
                                                </td>
                                                <td style="padding:6px 0; border-bottom:1px solid #EBE9EC; color:#252127; text-align:right;">{{ $class['active_count'] }}</td>
                                                <td style="padding:6px 0; border-bottom:1px solid #EBE9EC; color:#252127; text-align:right;">{{ $class['entries_count'] ?? '—' }} / {{ $class['exits_count'] ?? '—' }}</td>
                                                <td style="padding:6px 0; border-bottom:1px solid #EBE9EC; color:#252127; text-align:right; white-space:nowrap;">{{ \App\Services\Billing\Money::format($class['amount_cents']) }}</td>
                                            </tr>
                                        @endforeach
                                    @endforeach
                                </table>
                                <p style="margin:12px 0 0; font-size:13px; line-height:20px; color:#4F4653;">
                                    O detalhe por aluno (valor por aluno, parcela, acerto e saldo) está no relatório em PDF anexado.
                                </p>
                            </td>
                        </tr>
                    @endif

                    @if ($charge->boleto_url)
                        <tr>
                            <td align="center" style="padding:32px 32px 24px;">
                                <a href="{{ $charge->boleto_url }}" style="display:inline-block; padding:12px 28px; background-color:#72327E; color:#FFFFFF; font-size:15px; font-weight:600; text-decoration:none; border-radius:8px;">
                                    Ver boleto
                                </a>
                            </td>
                        </tr>
                    @endif

                    <tr>
                        <td style="padding:20px 32px; background-color:#F9F6F9; border-top:1px solid #EBE9EC;">
                            <table role="presentation" cellpadding="0" cellspacing="0">
                                <tr>
                                    <td style="padding-right:8px;">
                                        <span style="display:inline-block; width:8px; height:8px; border-radius:50%; background-color:#A9A06A;">&nbsp;</span>
                                    </td>
                                    <td>
                                        <span style="font-size:12px; font-weight:600; letter-spacing:0.02em; color:#403D25;">
                                            {{ config('app.name') }}
                                        </span>
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
