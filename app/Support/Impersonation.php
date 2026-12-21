<?php

namespace App\Support;

use App\Models\User;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Sesión de un administrador dentro de la cuenta de un cliente ("Suplantar usuario").
 *
 * Es un token de Sanctum del cliente con nombre `impersonation:{id del admin}` que vence solo.
 * El token del administrador no se toca: el panel lo guarda para volver.
 */
class Impersonation
{
    public const MINUTES = 60;
    private const PREFIX = 'impersonation:';

    public static function start(User $client, User $admin): string
    {
        return $client->createToken(self::PREFIX . $admin->id, ['*'], now()->addMinutes(self::MINUTES))->plainTextToken;
    }

    /** Administrador que usa la sesión actual del usuario, o null si es una sesión normal. */
    public static function admin(?User $user): ?User
    {
        $token = $user?->currentAccessToken();
        if (!$token instanceof PersonalAccessToken || !str_starts_with($token->name, self::PREFIX)) {
            return null;
        }

        return User::find((int) substr($token->name, strlen(self::PREFIX)));
    }

    public static function isActive(?User $user): bool
    {
        $token = $user?->currentAccessToken();

        return $token instanceof PersonalAccessToken && str_starts_with($token->name, self::PREFIX);
    }

    public static function expiresAt(?User $user): ?string
    {
        return self::isActive($user) ? $user->currentAccessToken()->expires_at?->toIso8601String() : null;
    }
}
