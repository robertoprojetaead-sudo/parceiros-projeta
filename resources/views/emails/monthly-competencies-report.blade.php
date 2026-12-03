<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Fechamento de competências — {{ $referenceMonth->format('m/Y') }}</title>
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
                                Fechamento de competências — {{ $referenceMonth->format('m/Y') }}
                            </h1>
                            <p style="margin:0 0 24px; font-size:15px; line-height:24px; color:#4F4653; text-align:center;">
                                {{ count($closed) }} boleto(s) enviado(s), {{ count($held ?? []) }} retido(s), {{ count($skipped) }} turma(s) pulada(s) e {{ count($failed) }} com falha.
                            </p>
                        </td>
                    </tr>

                    @if (count($held ?? []) > 0)
                        <tr>
                            <td style="padding:8px 32px 0;">
                                <h2 style="margin:0 0 8px; font-size:14px; color:#C0392B;">Alerta: confirmar boleto — retidos, não enviados ao Asaas</h2>
                                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse; font-size:13px;">
                                    <tr>
                                        <td style="padding:6px 0; border-bottom:1px solid #EBE9EC; color:#887B8E; font-weight:600;">Parceiro</td>
                                        <td style="padding:6px 0; border-bottom:1px solid #EBE9EC; color:#887B8E; font-weight:600;">Motivo</td>
                                        <td style="padding:6px 0; border-bottom:1px solid #EBE9EC; color:#887B8E; font-weight:600; text-align:right;">Valor</td>
                                    </tr>
                                    @foreach ($held as $item)
                                        <tr>
                                            <td style="padding:6px 0; border-bottom:1px solid #F6F5F6; color:#4F4653;">{{ $item['partner'] }}</td>
                                            <td style="padding:6px 0; border-bottom:1px solid #F6F5F6; color:#4F4653;">{{ $item['reason'] }}</td>
                                            <td style="padding:6px 0; border-bottom:1px solid #F6F5F6; color:#4F4653; text-align:right;">R$ {{ number_format((float) $item['value'], 2, ',', '.') }}</td>
                                        </tr>
                                    @endforeach
                                </table>
                            </td>
                        </tr>
                    @endif

                    @if (count($closed) > 0)
                        <tr>
                            <td style="padding:8px 32px 0;">
                                <h2 style="margin:0 0 8px; font-size:14px; color:#252127;">Boletos enviados</h2>
                                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse; font-size:13px;">
                                    <tr>
                                        <td style="padding:6px 0; border-bottom:1px solid #EBE9EC; color:#887B8E; font-weight:600;">Parceiro</td>
                                        <td style="padding:6px 0; border-bottom:1px solid #EBE9EC; color:#887B8E; font-weight:600;">Turmas</td>
                                        <td style="padding:6px 0; border-bottom:1px solid #EBE9EC; color:#887B8E; font-weight:600; text-align:right;">Valor</td>
                                    </tr>
                                    @foreach ($closed as $item)
                                        <tr>
                                            <td style="padding:6px 0; border-bottom:1px solid #F6F5F6; color:#4F4653;">{{ $item['partner'] }}</td>
                                            <td style="padding:6px 0; border-bottom:1px solid #F6F5F6; color:#4F4653;">{{ $item['schoolClass'] }}</td>
                                            <td style="padding:6px 0; border-bottom:1px solid #F6F5F6; color:#4F4653; text-align:right;">R$ {{ number_format((float) $item['value'], 2, ',', '.') }}</td>
                                        </tr>
                                    @endforeach
                                </table>
                            </td>
                        </tr>
                    @endif

                    @if (count($skipped) > 0)
                        <tr>
                            <td style="padding:24px 32px 0;">
                                <h2 style="margin:0 0 8px; font-size:14px; color:#252127;">Puladas — sem matrícula elegível</h2>
                                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse; font-size:13px;">
                                    <tr>
                                        <td style="padding:6px 0; border-bottom:1px solid #EBE9EC; color:#887B8E; font-weight:600;">Parceiro</td>
                                        <td style="padding:6px 0; border-bottom:1px solid #EBE9EC; color:#887B8E; font-weight:600;">Turma</td>
                                    </tr>
                                    @foreach ($skipped as $item)
                                        <tr>
                                            <td style="padding:6px 0; border-bottom:1px solid #F6F5F6; color:#4F4653;">{{ $item['partner'] }}</td>
                                            <td style="padding:6px 0; border-bottom:1px solid #F6F5F6; color:#4F4653;">{{ $item['schoolClass'] }}</td>
                                        </tr>
                                    @endforeach
                                </table>
                            </td>
                        </tr>
                    @endif

                    @if (count($failed) > 0)
                        <tr>
                            <td style="padding:24px 32px 0;">
                                <h2 style="margin:0 0 8px; font-size:14px; color:#C0392B;">Falharam — revisar</h2>
                                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse; font-size:13px;">
                                    <tr>
                                        <td style="padding:6px 0; border-bottom:1px solid #EBE9EC; color:#887B8E; font-weight:600;">Parceiro</td>
                                        <td style="padding:6px 0; border-bottom:1px solid #EBE9EC; color:#887B8E; font-weight:600;">Turma</td>
                                        <td style="padding:6px 0; border-bottom:1px solid #EBE9EC; color:#887B8E; font-weight:600;">Motivo</td>
                                    </tr>
                                    @foreach ($failed as $item)
                                        <tr>
                                            <td style="padding:6px 0; border-bottom:1px solid #F6F5F6; color:#4F4653;">{{ $item['partner'] }}</td>
                                            <td style="padding:6px 0; border-bottom:1px solid #F6F5F6; color:#4F4653;">{{ $item['schoolClass'] }}</td>
                                            <td style="padding:6px 0; border-bottom:1px solid #F6F5F6; color:#C0392B;">{{ $item['reason'] }}</td>
                                        </tr>
                                    @endforeach
                                </table>
                            </td>
                        </tr>
                    @endif

                    <tr>
                        <td align="center" style="padding:32px 32px 24px;">
                            <a href="{{ $chargesUrl }}" style="display:inline-block; padding:12px 28px; background-color:#72327E; color:#FFFFFF; font-size:15px; font-weight:600; text-decoration:none; border-radius:8px;">
                                Ver cobranças no sistema
                            </a>
                        </td>
                    </tr>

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
