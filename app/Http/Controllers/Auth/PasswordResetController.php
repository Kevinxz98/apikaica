<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\AdminLog;
use App\Support\Notifier;
use App\Support\PasswordReset;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

class PasswordResetController extends Controller
{
    /** "¿Olvidaste tu contraseña?": responde siempre igual, para no revelar qué correos tienen cuenta. */
    public function forgot(Request $request): JsonResponse
    {
        $data = $request->validate(
            ['email' => 'required|string|email|max:255'],
            ['email.*' => 'Escribe un correo válido.']
        );

        $user = User::where('email', $data['email'])->first();

        if ($user && PasswordReset::waitSeconds($user) === 0) {
            PasswordReset::reserve($user);
            // Después de responder: si no, la demora del envío delataría que la cuenta existe.
            dispatch(fn () => PasswordReset::send($user))->afterResponse();
        }

        return response()->json([
            'success' => true,
            'message' => 'Si hay una cuenta con ese correo, te enviaremos un enlace.',
        ]);
    }

    /** Guarda la contraseña nueva con el enlace recibido. */
    public function reset(Request $request): JsonResponse
    {
        $data = $request->validate([
            'id' => 'required|integer|min:1',
            'token' => 'required|string|max:255',
            'password' => 'required|string|min:8|max:72|confirmed',
        ], [
            'password.confirmed' => 'Las contraseñas no coinciden.',
            'password.*' => 'La contraseña debe tener entre 8 y 72 caracteres.',
        ]);

        $changed = DB::transaction(function () use ($data) {
            // Se bloquea la cuenta para que el mismo enlace no se use dos veces a la vez.
            $user = User::lockForUpdate()->find($data['id']);

            if (!$user || !Password::broker()->tokenExists($user, $data['token'])) {
                return false;
            }

            $user->forceFill([
                'password' => $data['password'],
                'remember_token' => Str::random(60),
                // Abrir el enlace demuestra que el correo es suyo.
                'email_verified_at' => $user->email_verified_at ?? now(),
            ])->save();

            // Quien tuviera la cuenta abierta con la contraseña anterior queda fuera.
            $user->tokens()->delete();
            Password::broker()->deleteToken($user);

            Notifier::passwordChanged($user);

            return true;
        });

        if (!$changed) {
            return response()->json(['message' => 'El enlace venció o ya se usó.'], 410);
        }

        return response()->json(['success' => true, 'message' => 'Contraseña actualizada correctamente']);
    }

    /** Un administrador le envía el enlace a un cliente. No ve ni elige la contraseña. */
    public function sendToClient(int $id): JsonResponse
    {
        $client = User::find($id);

        if (!$client) {
            return response()->json(['message' => 'Cliente no encontrado'], 404);
        }

        if ($wait = PasswordReset::waitSeconds($client)) {
            return response()->json(['message' => 'Ya enviamos un correo hace poco.', 'retry_after' => $wait], 429);
        }

        PasswordReset::reserve($client);

        if (!PasswordReset::send($client)) {
            return response()->json(['message' => 'No pudimos enviar el correo. Inténtalo de nuevo más tarde.'], 502);
        }

        AdminLog::record('cliente.resetear_contrasena', [
            'tipo' => 'cliente',
            'id' => $client->id,
            'nombre' => $client->name,
            'email' => $client->email,
        ]);

        return response()->json(['success' => true, 'message' => 'Correo enviado', 'email' => $client->email]);
    }
}
