<?php

namespace App\Support;

use App\Mail\ResetPasswordMessage;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;

/**
 * Enlace para crear una contraseña nueva. Usa los tokens de Laravel
 * (`password_reset_tokens`): vencen en 60 minutos, sirven una vez y se guardan cifrados.
 */
class PasswordReset
{
    private const THROTTLE = 'reset-password';

    public static function waitSeconds(User $user): int
    {
        return MailThrottle::waitSeconds(self::THROTTLE, $user);
    }

    /** Reserva el envío, para que dos peticiones seguidas no manden dos correos. */
    public static function reserve(User $user): void
    {
        MailThrottle::hit(self::THROTTLE, $user);
    }

    /** Envía el enlace. Devuelve false si el servidor de correo falla; nunca lanza la excepción. */
    public static function send(User $user): bool
    {
        try {
            $link = rtrim(config('app.panel_url'), '/') . '/auth/reset-password?' . http_build_query([
                'id' => $user->id,
                'token' => Password::broker()->createToken($user),
            ]);
            Mail::to($user->email)->send(new ResetPasswordMessage($link, (int) config('auth.passwords.users.expire')));

            return true;
        } catch (\Throwable $e) {
            MailThrottle::release(self::THROTTLE, $user);
            Log::error('Error enviando el enlace de contraseña', ['user_id' => $user->id, 'error' => $e->getMessage()]);

            return false;
        }
    }
}
