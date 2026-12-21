<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;

/** Límite de correos de un mismo tipo por cuenta: uno por minuto y cinco por hora. */
class MailThrottle
{
    private const WAIT_SECONDS = 60;
    private const MAX_PER_HOUR = 5;

    /** Segundos que faltan para poder enviar otro correo (0 = ya se puede). */
    public static function waitSeconds(string $type, User $user): int
    {
        foreach ([[self::minuteKey($type, $user), 1], [self::hourKey($type, $user), self::MAX_PER_HOUR]] as [$key, $max]) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                return max(1, RateLimiter::availableIn($key));
            }
        }

        return 0;
    }

    public static function hit(string $type, User $user): void
    {
        RateLimiter::hit(self::minuteKey($type, $user), self::WAIT_SECONDS);
        RateLimiter::hit(self::hourKey($type, $user), 3600);
    }

    /** El correo no salió: se puede reintentar sin esperar el minuto. */
    public static function release(string $type, User $user): void
    {
        RateLimiter::clear(self::minuteKey($type, $user));
    }

    private static function minuteKey(string $type, User $user): string
    {
        // Con el correo en la clave, un correo nuevo no hereda la espera del anterior.
        return "{$type}:minute:{$user->id}:" . sha1(mb_strtolower($user->email));
    }

    private static function hourKey(string $type, User $user): string
    {
        return "{$type}:hour:{$user->id}";
    }
}
