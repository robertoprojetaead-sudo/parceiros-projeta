<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Defina sua senha</title>
</head>
<body style="margin:0; padding:0; background-color:#F6F5F6; font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background-color:#F6F5F6; padding:32px 16px;">
        <tr>
            <td align="center">
                <table role="presentation" width="480" cellpadding="0" cellspacing="0" style="max-width:480px; width:100%; background-color:#FFFFFF; border-radius:12px; overflow:hidden; border:1px solid #EBE9EC;">
                    <tr>
                        <td align="center" style="padding:32px 32px 16px;">
                            <img src="{{ asset('apple-touch-icon.png') }}" width="56" height="56" alt="{{ config('app.name') }}" style="display:block; border-radius:12px;">
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:8px 32px 0;">
                            <h1 style="margin:0 0 16px; font-size:20px; line-height:28px; color:#252127; text-align:center;">
                                Defina sua senha
                            </h1>
                            <p style="margin:0 0 16px; font-size:15px; line-height:24px; color:#4F4653;">
                                Olá, {{ $name }}!
                            </p>
                            <p style="margin:0 0 16px; font-size:15px; line-height:24px; color:#4F4653;">
                                Uma conta foi criada para você no {{ config('app.name') }}. Clique no botão
                                abaixo para escolher sua senha e acessar o sistema.
                            </p>
                        </td>
                    </tr>
                    <tr>
                        <td align="center" style="padding:8px 32px 24px;">
                            <a href="{{ $url }}" style="display:inline-block; padding:12px 28px; background-color:#72327E; color:#FFFFFF; font-size:15px; font-weight:600; text-decoration:none; border-radius:8px;">
                                Definir senha
                            </a>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding:0 32px 32px;">
                            <p style="margin:0 0 8px; font-size:13px; line-height:20px; color:#887B8E;">
                                Este link expira em {{ $expireMinutes }} minutos. Se você não esperava este
                                e-mail, pode ignorá-lo com segurança — nenhuma senha será alterada.
                            </p>
                            <p style="margin:0; font-size:13px; line-height:20px; color:#887B8E; word-break:break-all;">
                                Se o botão não funcionar, copie e cole este link no navegador:<br>
                                <a href="{{ $url }}" style="color:#72327E;">{{ $url }}</a>
                            </p>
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
