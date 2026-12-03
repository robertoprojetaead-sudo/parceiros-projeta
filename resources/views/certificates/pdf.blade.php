<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <title>Certificado</title>
    <style>
        body {
            font-family: 'DejaVu Sans', sans-serif;
            color: #1a1a1a;
            text-align: center;
            padding: 80px 60px;
        }
        .border {
            border: 4px double #2b3a4a;
            padding: 60px 40px;
        }
        h1 {
            font-size: 28px;
            letter-spacing: 2px;
            text-transform: uppercase;
            margin-bottom: 40px;
        }
        p {
            font-size: 16px;
            line-height: 1.8;
        }
        .student-name {
            font-size: 22px;
            font-weight: bold;
            margin: 20px 0;
        }
        .meta {
            margin-top: 60px;
            font-size: 12px;
            color: #555;
        }
    </style>
</head>
<body>
    <div class="border">
        <h1>Certificado de Conclusão</h1>

        <p>Certificamos que</p>
        <p class="student-name">{{ $certificate->student_name_snapshot }}</p>
        <p>
            concluiu o curso de <strong>{{ $certificate->course_name_snapshot }}</strong>,
            com carga horária de <strong>{{ $certificate->workload_hours_snapshot }} horas</strong>.
        </p>
        @if ($certificate->coordinator_name_snapshot)
            <p>Coordenação: {{ $certificate->coordinator_name_snapshot }}</p>
        @endif

        <div class="meta">
            Emitido em {{ $certificate->issued_at?->format('d/m/Y') }} · Certificado #{{ $certificate->id }}
        </div>
    </div>
</body>
</html>
