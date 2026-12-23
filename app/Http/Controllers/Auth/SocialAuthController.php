<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\SocialAccount;
use App\Models\User;
use App\Support\Notifier;
use App\Support\SocialProvider;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Registro e inicio de sesión con Google y GitHub. */
class SocialAuthController extends Controller
{
    /** Proveedores configurados, con lo que el panel necesita para enviar a la persona allí. Nada es secreto. */
    public function providers(): JsonResponse
    {
        $providers = [];
        foreach (SocialProvider::PROVIDERS as $provider) {
            if (SocialProvider::isEnabled($provider)) {
                $providers[$provider] = [
                    'client_id' => config("services.$provider.client_id"),
                    'redirect_uri' => SocialProvider::redirectUri($provider),
                ];
            }
        }

        return response()->json(['providers' => (object) $providers]);
    }

    /** Cambia el código del proveedor por una sesión; crea la cuenta si no existe. */
    public function login(Request $request, string $provider): JsonResponse
    {
        if (!SocialProvider::isEnabled($provider)) {
            return response()->json(['message' => 'Este inicio de sesión no está disponible.'], 404);
        }

        $data = $request->validate([
            'code' => 'required|string|max:2048',
            'code_verifier' => ['required', 'string', 'regex:/^[A-Za-z0-9._~-]{43,128}$/'],
        ]);

        $profile = SocialProvider::profile($provider, $data['code'], $data['code_verifier']);
        if (!$profile) {
            return response()->json(['message' => 'No pudimos confirmar tu cuenta. Inténtalo de nuevo.'], 422);
        }

        try {
            $result = DB::transaction(fn () => $this->resolve($provider, $profile));
        } catch (UniqueConstraintViolationException) {
            // Dos accesos a la vez crearon la misma cuenta: la segunda vez ya se encuentra.
            try {
                $result = DB::transaction(fn () => $this->resolve($provider, $profile));
            } catch (UniqueConstraintViolationException) {
                $result = null;
            }
        }

        if (!$result) {
            return response()->json([
                'message' => 'Tu cuenta no tiene un correo verificado que podamos usar. Verifícalo o regístrate con correo y contraseña.',
                'reason' => 'email',
            ], 409);
        }

        [$user, $created, $passwordCleared, $linked] = $result;

        if ($created) {
            Notifier::registered($user, $provider === 'github' ? 'GitHub' : 'Google');
        } elseif ($linked) {
            Notifier::socialLinked($user, $provider);
        }

        return response()->json([
            'message' => 'Inicio de sesión exitoso',
            'user' => $user,
            'roles' => $user->getRoleNames(),
            'token' => $user->createToken('api-token')->plainTextToken,
            'created' => $created,
            'password_cleared' => $passwordCleared,
        ]);
    }

    /** @return array{0: User, 1: bool, 2: bool, 3: bool}|null [usuario, es nuevo, se anuló su contraseña, se unió el proveedor] */
    private function resolve(string $provider, array $profile): ?array
    {
        $link = SocialAccount::where('provider', $provider)->where('provider_user_id', $profile['id'])->first();
        if ($link) {
            return [$link->user, false, false, false];
        }

        $email = $profile['email'] ? mb_strtolower(trim($profile['email'])) : null;
        if (!$email || mb_strlen($email) > 255) {
            return null;
        }

        $user = User::where('email', $email)->lockForUpdate()->first();
        // La base considera iguales "jose" y "josé"; aquí no: serían personas distintas.
        if ($user && mb_strtolower($user->email) !== $email) {
            return null;
        }

        $created = !$user;
        $passwordCleared = false;

        if (!$user) {
            $user = User::create([
                'name' => Str::limit(trim((string) $profile['name']) ?: Str::before($email, '@'), 250, ''),
                'email' => $email,
                // Nadie la conoce: si quiere una, la crea con "¿Olvidaste tu contraseña?".
                'password' => Str::random(64),
            ]);
            $user->forceFill(['email_verified_at' => now()])->save();
            $user->assignRole('client');
        } elseif (!$user->email_verified_at) {
            // Nadie había demostrado que este correo fuera suyo: quien creó la cuenta pudo ser otra
            // persona. Se le quita todo acceso antes de entregarla a la dueña del correo.
            $user->forceFill([
                'password' => Str::random(64),
                'remember_token' => Str::random(60),
                'email_verified_at' => now(),
            ])->save();
            $user->tokens()->delete();
            $user->socialAccounts()->delete();
            DB::table('password_reset_tokens')->where('email', $user->email)->delete();
            $passwordCleared = true;
        }

        $user->socialAccounts()->create([
            'provider' => $provider,
            'provider_user_id' => $profile['id'],
            'email' => $email,
        ]);

        return [$user, $created, $passwordCleared, true];
    }
}
