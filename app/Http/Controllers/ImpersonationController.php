<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\AdminLog;
use App\Support\Impersonation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ImpersonationController extends Controller
{
    /** Un administrador entra a la cuenta de un cliente. Exige motivo y queda en logs-admin. */
    public function start(Request $request, int $id): JsonResponse
    {
        $admin = $request->user();

        // Desde una cuenta suplantada no se puede suplantar a otra.
        if (Impersonation::isActive($admin)) {
            return response()->json(['message' => 'Primero vuelve a tu cuenta.'], 403);
        }

        $client = User::find($id);

        if (!$client) {
            return response()->json(['message' => 'Cliente no encontrado'], 404);
        }
        if ($client->is($admin)) {
            return response()->json(['message' => 'No puedes suplantarte a ti mismo'], 403);
        }
        if ($client->hasRole('admin') || $client->getAllPermissions()->isNotEmpty()) {
            return response()->json(['message' => 'No se puede suplantar a un administrador'], 403);
        }

        $data = $request->validate(
            ['reason' => 'required|string|min:5|max:500'],
            ['reason.*' => 'Escribe el motivo, de entre 5 y 500 caracteres.']
        );

        $token = Impersonation::start($client, $admin);

        AdminLog::record('cliente.suplantar_inicio', [
            'tipo' => 'cliente',
            'id' => $client->id,
            'nombre' => $client->name,
            'email' => $client->email,
            'motivo' => $data['reason'],
            'minutos' => Impersonation::MINUTES,
        ]);

        return response()->json([
            'success' => true,
            'token' => $token,
            'expires_in_minutes' => Impersonation::MINUTES,
        ]);
    }

    /** Termina la suplantación: el token temporal deja de servir. */
    public function stop(Request $request): JsonResponse
    {
        $client = $request->user();
        $admin = Impersonation::admin($client);

        if (!Impersonation::isActive($client)) {
            return response()->json(['message' => 'Esta sesión no es una suplantación.'], 409);
        }

        $client->currentAccessToken()->delete();

        AdminLog::record('cliente.suplantar_fin', [
            'tipo' => 'cliente',
            'id' => $client->id,
            'nombre' => $client->name,
            'email' => $client->email,
        ], [], $admin);

        return response()->json(['success' => true]);
    }
}
