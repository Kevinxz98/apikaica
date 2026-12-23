<?php

namespace App\Http\Controllers;

use App\Http\Resources\UserResource;
use App\Models\User;
use App\Support\AdminLog;
use App\Support\ClientEraser;
use App\Support\EmailVerification;
use App\Support\Notifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Cuentas de los clientes, gestionadas desde el panel de administración.
 * Cada cambio queda en storage/logs-admin (ver App\Support\AdminLog).
 */
class AdminClientController extends Controller
{
    private const ACCOUNT_FIELDS = ['name', 'email'];

    /** Columnas que no admiten null: vacío significa "sin cambios". */
    private const NOT_NULL_FIELDS = ['language', 'timezone'];

    public function update(Request $request, int $id): JsonResponse
    {
        $client = User::with('profile')->find($id);

        if (!$client) {
            return response()->json(['message' => 'Cliente no encontrado'], 404);
        }

        // Cambiar el correo de un administrador permitiría quedarse con su cuenta.
        if ($client->hasRole('admin') && !$request->user()->hasRole('admin')) {
            return response()->json(['message' => 'Solo un administrador puede editar a otro administrador'], 403);
        }

        $validated = $request->validate([
            'name' => 'sometimes|required|string|min:2|max:255',
            'email' => ['sometimes', 'required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($client->id)],
            'phone_number' => 'sometimes|nullable|string|max:20',
            'age' => 'sometimes|nullable|integer|min:1|max:120',
            'bio' => 'sometimes|nullable|string|max:500',
            'language' => 'sometimes|nullable|string|max:10',
            'timezone' => 'sometimes|nullable|string|max:50',
        ], [
            'name.*' => 'Escribe un nombre de entre 2 y 255 caracteres.',
            'email.unique' => 'Ya hay otra cuenta con este correo.',
            'email.*' => 'Escribe un correo válido.',
            'phone_number.*' => 'El teléfono puede tener máximo 20 caracteres.',
            'age.*' => 'Escribe una edad entre 1 y 120.',
            'bio.*' => 'La descripción puede tener máximo 500 caracteres.',
            'language.*' => 'El idioma no es válido.',
            'timezone.*' => 'La zona horaria no es válida.',
        ]);

        foreach (self::NOT_NULL_FIELDS as $field) {
            if (!isset($validated[$field])) {
                unset($validated[$field]);
            }
        }

        $account = array_intersect_key($validated, array_flip(self::ACCOUNT_FIELDS));
        $profile = array_diff_key($validated, $account);

        $before = array_merge(
            $client->only(self::ACCOUNT_FIELDS),
            $client->profile?->only(array_keys($profile)) ?? []
        );
        $changes = AdminLog::diff($before, $validated);

        $verificationSent = null;

        if ($changes) {
            DB::transaction(function () use ($client, $account, $profile, $changes) {
                $client->fill($account);
                // El correo nuevo todavía no lo ha confirmado nadie.
                if (isset($changes['email'])) {
                    $client->email_verified_at = null;
                }
                $client->save();

                if (array_intersect_key($profile, $changes)) {
                    $client->profile()->updateOrCreate(['user_id' => $client->id], $profile);
                }
            });

            AdminLog::record('cliente.editar', [
                'tipo' => 'cliente',
                'id' => $client->id,
                'nombre' => $client->name,
                'email' => $client->email,
            ], $changes);

            if (isset($changes['email'])) {
                $verificationSent = EmailVerification::send($client);
                Notifier::emailChanged($client);
            }
        }

        $client = User::with(['profile', 'roles', 'permissions', 'chatbots'])->withCount('chatbots')->find($client->id);

        return response()->json([
            'success' => true,
            'message' => $changes ? 'Cliente actualizado correctamente' : 'No había cambios que guardar',
            'changed' => array_keys($changes),
            // null = el correo no cambió; false = cambió pero no se pudo enviar el enlace.
            'verification_sent' => $verificationSent,
            'data' => new UserResource($client),
        ]);
    }

    /**
     * Elimina la cuenta con todos sus datos y deja constancia en `deleted_clients`.
     * No se puede deshacer: por eso se exige escribir el correo del cliente y el motivo.
     */
    public function destroy(Request $request, int $id): JsonResponse
    {
        $client = User::find($id);

        if (!$client) {
            return response()->json(['message' => 'Cliente no encontrado'], 404);
        }
        if ($client->is($request->user())) {
            return response()->json(['message' => 'No puedes eliminar tu propia cuenta desde aquí'], 403);
        }
        if ($client->hasRole('admin')) {
            return response()->json(['message' => 'No se puede eliminar a un administrador'], 403);
        }

        $validated = $request->validate([
            'confirm_email' => ['required', 'string', function ($attribute, $value, $fail) use ($client) {
                if (mb_strtolower(trim($value)) !== mb_strtolower($client->email)) {
                    $fail('El correo no coincide con el del cliente.');
                }
            }],
            'reason' => 'required|string|min:5|max:500',
        ], [
            'confirm_email.required' => 'Escribe el correo del cliente para confirmar.',
            'reason.*' => 'Escribe el motivo, de entre 5 y 500 caracteres.',
        ]);

        $record = ClientEraser::erase($client, $request->user(), $validated['reason'], $request->ip());

        AdminLog::record('cliente.eliminar', [
            'tipo' => 'cliente',
            'id' => $record->original_user_id,
            'nombre' => $record->name,
            'email' => $record->email,
            'constancia' => $record->id,
            'motivo' => $record->reason,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Cliente eliminado correctamente',
            'record_id' => $record->id,
        ]);
    }
}
