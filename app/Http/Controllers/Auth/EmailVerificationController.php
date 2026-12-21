<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\AdminLog;
use App\Support\EmailVerification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EmailVerificationController extends Controller
{
    /** Confirma el correo con el enlace recibido. No requiere sesión: puede abrirse en otro equipo. */
    public function verify(Request $request): JsonResponse
    {
        $data = $request->validate([
            'id' => 'required|integer|min:1',
            'expires' => 'required|integer|min:1',
            'signature' => 'required|string|size:64',
        ]);

        $user = User::find($data['id']);

        // Misma respuesta si la cuenta no existe, para no revelar cuáles hay.
        if (!$user || !EmailVerification::isValid($user, (int) $data['expires'], $data['signature'])) {
            return response()->json(['message' => 'El enlace venció o no es válido.'], 422);
        }

        $already = $user->hasVerifiedEmail();
        if (!$already) {
            $user->markEmailAsVerified();
        }

        return response()->json([
            'success' => true,
            'message' => $already ? 'Tu correo ya estaba confirmado' : 'Correo confirmado',
            'user_id' => $user->id,
            'email_verified_at' => $user->email_verified_at,
        ]);
    }

    /** El propio usuario pide otro enlace. */
    public function resend(Request $request): JsonResponse
    {
        return $this->sendTo($request->user());
    }

    /** Un administrador le envía otro enlace a un cliente. */
    public function resendToClient(int $id): JsonResponse
    {
        $client = User::find($id);

        if (!$client) {
            return response()->json(['message' => 'Cliente no encontrado'], 404);
        }

        $response = $this->sendTo($client);

        if ($response->isSuccessful()) {
            AdminLog::record('cliente.reenviar_verificacion', [
                'tipo' => 'cliente',
                'id' => $client->id,
                'nombre' => $client->name,
                'email' => $client->email,
            ]);
        }

        return $response;
    }

    private function sendTo(User $user): JsonResponse
    {
        if ($user->hasVerifiedEmail()) {
            return response()->json([
                'message' => 'Este correo ya está confirmado',
                'email_verified_at' => $user->email_verified_at,
            ], 409);
        }

        if ($wait = EmailVerification::waitSeconds($user)) {
            return response()->json([
                'message' => 'Ya enviamos un correo hace poco.',
                'retry_after' => $wait,
            ], 429);
        }

        if (!EmailVerification::send($user)) {
            return response()->json(['message' => 'No pudimos enviar el correo. Inténtalo de nuevo más tarde.'], 502);
        }

        return response()->json(['success' => true, 'message' => 'Correo enviado', 'email' => $user->email]);
    }
}
