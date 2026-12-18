<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Reporte de fallo en Kaica</title>
</head>
<body style="margin:0;padding:24px;background:#f5f9ff;font-family:Arial,Helvetica,sans-serif;color:#0f172a;">
    <table width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;margin:0 auto;background:#ffffff;border-radius:12px;overflow:hidden;border:1px solid #e5edfb;">
        <tr>
            <td style="padding:20px 24px;background:#d97706;color:#ffffff;">
                <h1 style="margin:0;font-size:20px;">Nuevo reporte de fallo</h1>
                <p style="margin:4px 0 0;font-size:13px;opacity:.9;">Enviado desde el panel de Kaica</p>
            </td>
        </tr>
        <tr>
            <td style="padding:24px;">
                <table width="100%" cellpadding="6" cellspacing="0" style="font-size:14px;">
                    <tr><td style="width:120px;color:#64748b;">Agente</td><td><strong>{{ $data['service_name'] }}</strong> <span style="color:#94a3b8;">(id {{ $data['service_id'] }})</span></td></tr>
                    <tr><td style="color:#64748b;">Usuario</td><td>{{ $data['name'] }} <span style="color:#94a3b8;">(id {{ $data['user_id'] }})</span></td></tr>
                    <tr><td style="color:#64748b;">Correo</td><td><a href="mailto:{{ $data['email'] }}">{{ $data['email'] }}</a></td></tr>
                    <tr><td style="color:#64748b;">Fecha</td><td>{{ $data['sent_at'] }}</td></tr>
                    @if (!empty($data['page_url']))
                    <tr><td style="color:#64748b;">Página</td><td>{{ $data['page_url'] }}</td></tr>
                    @endif
                </table>

                <h2 style="margin:20px 0 8px;font-size:15px;">Descripción del fallo</h2>
                <div style="padding:14px 16px;background:#f8fbff;border:1px solid #e5edfb;border-radius:8px;font-size:14px;line-height:1.6;white-space:pre-line;">{{ $data['issueDescription'] }}</div>

                <h2 style="margin:20px 0 8px;font-size:15px;">Pasos para reproducir</h2>
                <div style="padding:14px 16px;background:#f8fbff;border:1px solid #e5edfb;border-radius:8px;font-size:14px;line-height:1.6;white-space:pre-line;">{{ ($data['stepsToReproduce'] ?? null) ?: 'No indicó pasos.' }}</div>

                <p style="margin:20px 0 0;font-size:12px;color:#94a3b8;">Navegador: {{ $data['user_agent'] ?: '—' }}</p>
                <p style="margin:8px 0 0;font-size:12px;color:#94a3b8;">Puedes responder directamente a este correo para contestarle a {{ $data['name'] }}.</p>
            </td>
        </tr>
    </table>
</body>
</html>
