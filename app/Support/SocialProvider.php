<?php

namespace App\Support;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Habla con Google y GitHub para saber quién inicia sesión.
 *
 * El navegador vuelve al panel con un código de un solo uso; aquí se cambia por los datos de la
 * cuenta usando la clave secreta, que nunca sale del servidor.
 */
class SocialProvider
{
    public const PROVIDERS = ['google', 'github'];

    public static function isEnabled(string $provider): bool
    {
        return in_array($provider, self::PROVIDERS, true)
            && config("services.$provider.client_id")
            && config("services.$provider.client_secret");
    }

    /** Dirección a la que vuelve el proveedor. Debe ser idéntica a la registrada en él. */
    public static function redirectUri(string $provider): string
    {
        $base = config('app.social_callback_url') ?: rtrim(config('app.panel_url'), '/') . '/auth/callback';

        return rtrim($base, '/') . "/$provider";
    }

    /**
     * Datos de la cuenta, o null si el código no sirve o el proveedor falla.
     * `email` solo viene si el proveedor confirma que está verificado.
     *
     * @return array{id: string, name: ?string, email: ?string}|null
     */
    public static function profile(string $provider, string $code, string $verifier): ?array
    {
        try {
            $token = Http::asForm()->acceptJson()->timeout(10)->post(
                $provider === 'google' ? 'https://oauth2.googleapis.com/token' : 'https://github.com/login/oauth/access_token',
                [
                    'grant_type' => 'authorization_code',
                    'client_id' => config("services.$provider.client_id"),
                    'client_secret' => config("services.$provider.client_secret"),
                    'code' => $code,
                    'code_verifier' => $verifier,
                    'redirect_uri' => self::redirectUri($provider),
                ]
            );

            // GitHub responde 200 también cuando el código no sirve.
            if (!is_string($token->json('access_token'))) {
                // Solo el nombre del error: nunca el código ni las claves.
                Log::warning("Acceso con $provider rechazado", ['status' => $token->status(), 'error' => $token->json('error')]);

                return null;
            }

            return $provider === 'google' ? self::google($token->json('access_token')) : self::github($token->json('access_token'));
        } catch (\Throwable $e) {
            Log::error("No se pudo consultar a $provider", ['tipo' => $e::class]);

            return null;
        }
    }

    private static function google(string $token): ?array
    {
        $user = Http::withToken($token)->acceptJson()->timeout(10)->get('https://openidconnect.googleapis.com/v1/userinfo')->throw()->json();

        return empty($user['sub']) ? null : [
            'id' => (string) $user['sub'],
            'name' => $user['name'] ?? null,
            'email' => ($user['email_verified'] ?? false) === true ? ($user['email'] ?? null) : null,
        ];
    }

    private static function github(string $token): ?array
    {
        $api = fn (string $path) => Http::withToken($token)->accept('application/vnd.github+json')
            ->withUserAgent('Kaica')->timeout(10)->get("https://api.github.com/$path")->throw()->json();

        $user = $api('user');
        if (empty($user['id'])) {
            return null;
        }

        // El correo del perfil puede no estar verificado: se usa el principal de la lista.
        $email = collect($api('user/emails'))->first(fn ($e) => ($e['primary'] ?? false) === true && ($e['verified'] ?? false) === true);

        return [
            'id' => (string) $user['id'],
            'name' => $user['name'] ?? $user['login'] ?? null,
            'email' => $email['email'] ?? null,
        ];
    }
}
