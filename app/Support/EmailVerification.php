<?php

namespace App\Support;

use App\Mail\VerifyEmailMessage;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Confirmación del correo de una cuenta.
 *
 * El enlace abre el panel, que lo confirma contra POST /auth/verify-email. Va firmado
 * con la clave de la aplicación e incluye el correo: si el correo cambia, deja de servir.
 *
 * Cuando exista el acceso con Google o GitHub no hay que enviar nada si el proveedor
 * ya confirmó el correo: basta con $user->markEmailAsVerified().
 */
class EmailVerification
{
    public const VALID_HOURS = 48;

    private const THROTTLE = 'verify-email';

    /** Segundos que faltan para poder enviar otro correo (0 = ya se puede). */
    public static function waitSeconds(User $user): int
    {
        return MailThrottle::waitSeconds(self::THROTTLE, $user);
    }

    /** Envía el enlace. Devuelve false si el servidor de correo falla; nunca lanza la excepción. */
    public static function send(User $user): bool
    {
        // Se cuenta antes de enviar, para que dos clics seguidos no manden dos correos.
        MailThrottle::hit(self::THROTTLE, $user);

        try {
            Mail::to($user->email)->send(new VerifyEmailMessage($user->name, self::link($user), self::VALID_HOURS));

            return true;
        } catch (\Throwable $e) {
            MailThrottle::release(self::THROTTLE, $user);
            Log::error('Error enviando la verificación de correo', ['user_id' => $user->id, 'error' => $e->getMessage()]);

            return false;
        }
    }

    public static function link(User $user): string
    {
        $expires = now()->addHours(self::VALID_HOURS)->getTimestamp();

        return rtrim(config('app.panel_url'), '/') . '/auth/verify-email?' . http_build_query([
            'id' => $user->id,
            'expires' => $expires,
            'signature' => self::signature($user, $expires),
        ]);
    }

    public static function isValid(User $user, int $expires, string $signature): bool
    {
        return hash_equals(self::signature($user, $expires), $signature) && $expires >= now()->getTimestamp();
    }

    private static function signature(User $user, int $expires): string
    {
        return hash_hmac(
            'sha256',
            implode('|', ['verify-email', $user->id, mb_strtolower($user->email), $expires]),
            config('app.key')
        );
    }
}
