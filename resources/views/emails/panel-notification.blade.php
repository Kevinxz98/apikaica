<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
</head>
<body style="margin:0;padding:24px;background:#f5f9ff;font-family:Arial,Helvetica,sans-serif;color:#0f172a;">
    <table width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;margin:0 auto;background:#ffffff;border-radius:12px;overflow:hidden;border:1px solid #e5edfb;">
        <tr>
            <td style="padding:20px 24px;background:#2563eb;color:#ffffff;">
                <h1 style="margin:0;font-size:20px;">{{ $title }}</h1>
                <p style="margin:4px 0 0;font-size:13px;">Un aviso del equipo de Kaica</p>
            </td>
        </tr>
        <tr>
            <td style="padding:24px;font-size:15px;line-height:1.6;">
                <p style="margin:0 0 20px;">{!! nl2br(e($body)) !!}</p>
                <p style="margin:0 0 20px;">
                    <a href="{{ $link }}" style="display:inline-block;padding:12px 24px;background:#2563eb;color:#ffffff;text-decoration:none;border-radius:8px;font-weight:bold;">Abrir Kaica</a>
                </p>
                <p style="margin:0;font-size:12px;color:#64748b;">Puedes dejar de recibir estos correos en "Editar perfil", dentro del panel.</p>
            </td>
        </tr>
    </table>
</body>
</html>
