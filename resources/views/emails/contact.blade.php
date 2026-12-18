<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Nuevo contacto desde kaica.co</title>
</head>
<body style="margin:0;padding:24px;background:#f5f9ff;font-family:Arial,Helvetica,sans-serif;color:#0f172a;">
    <table width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;margin:0 auto;background:#ffffff;border-radius:12px;overflow:hidden;border:1px solid #e5edfb;">
        <tr>
            <td style="padding:20px 24px;background:#2563eb;color:#ffffff;">
                <h1 style="margin:0;font-size:20px;">Nuevo mensaje de contacto</h1>
                <p style="margin:4px 0 0;font-size:13px;opacity:.9;">Enviado desde el formulario de kaica.co</p>
            </td>
        </tr>
        <tr>
            <td style="padding:24px;">
                <table width="100%" cellpadding="6" cellspacing="0" style="font-size:14px;">
                    <tr><td style="width:110px;color:#64748b;">Nombre</td><td><strong>{{ $data['name'] }}</strong></td></tr>
                    <tr><td style="color:#64748b;">Correo</td><td><a href="mailto:{{ $data['email'] }}">{{ $data['email'] }}</a></td></tr>
                    <tr><td style="color:#64748b;">Teléfono</td><td>{{ ($data['phone'] ?? null) ?: '—' }}</td></tr>
                    <tr><td style="color:#64748b;">Empresa</td><td>{{ ($data['company'] ?? null) ?: '—' }}</td></tr>
                    <tr><td style="color:#64748b;">Asunto</td><td>{{ $data['subject'] }}</td></tr>
                </table>
                <h2 style="margin:20px 0 8px;font-size:15px;">Mensaje</h2>
                <div style="padding:14px 16px;background:#f8fbff;border:1px solid #e5edfb;border-radius:8px;font-size:14px;line-height:1.6;white-space:pre-line;">{{ $data['message'] }}</div>
                <p style="margin:20px 0 0;font-size:12px;color:#94a3b8;">Puede responder directamente a este correo para contestarle a {{ $data['name'] }}.</p>
            </td>
        </tr>
    </table>
</body>
</html>
