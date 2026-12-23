<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ManagesChatbots;
use App\Models\chatbot_usage_logs;
use App\Models\Chatbots;
use App\Support\AdminLog;
use App\Support\Notifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Agentes de los clientes, gestionados desde el panel de administración.
 * Cada cambio queda en storage/logs-admin (ver App\Support\AdminLog).
 */
class AdminAgentController extends Controller
{
    use ManagesChatbots;

    /** status 3 = eliminado (por el cliente o desde el panel). */
    private const DELETED = 3;

    /** Agente de cualquier cliente, con los datos básicos de su dueño. */
    public function show(string $public_key): JsonResponse
    {
        $chatbot = $this->findChatbot($public_key);
        if ($chatbot instanceof JsonResponse) {
            return $chatbot;
        }

        return response()->json($this->withOwner($chatbot));
    }

    public function update(Request $request, string $public_key): JsonResponse
    {
        $chatbot = $this->findChatbot($public_key);
        if ($chatbot instanceof JsonResponse) {
            return $chatbot;
        }

        $before = $chatbot->attributesToArray();
        $chatbot = $this->applyChatbotUpdate($request, $chatbot);
        $changes = AdminLog::diff($before, $chatbot->fresh()->attributesToArray());

        if ($changes) {
            AdminLog::record('agente.editar', $this->target($chatbot), $changes);
            Notifier::agentChanged($chatbot, 'edited', $request->user());
        }

        return response()->json([
            'message' => $changes ? 'Agente actualizado correctamente' : 'No había cambios que guardar',
            'changed' => array_keys($changes),
            'data' => $this->withOwner($chatbot->fresh()),
        ]);
    }

    /** Activa o desactiva el agente de un cliente. */
    public function toggleStatus(Request $request, string $public_key): JsonResponse
    {
        $validated = $request->validate([
            'estadoActivacion' => 'required|string|in:Activo,Inactivo',
        ], [
            'estadoActivacion.required' => 'Indica si el agente debe quedar Activo o Inactivo.',
            'estadoActivacion.in' => 'El estado debe ser Activo o Inactivo.',
        ]);

        $chatbot = $this->findChatbot($public_key);
        if ($chatbot instanceof JsonResponse) {
            return $chatbot;
        }

        $before = $chatbot->only('estadoActivacion');
        $chatbot->update($validated);
        $changes = AdminLog::diff($before, $validated);

        if ($changes) {
            $action = $validated['estadoActivacion'] === 'Activo' ? 'agente.activar' : 'agente.desactivar';
            AdminLog::record($action, $this->target($chatbot), $changes);
            Notifier::agentChanged($chatbot, $validated['estadoActivacion'] === 'Activo' ? 'activated' : 'deactivated', $request->user());
        }

        return response()->json([
            'message' => 'Estado actualizado correctamente',
            'estadoActivacion' => $chatbot->estadoActivacion,
        ]);
    }

    /**
     * Elimina el agente como cuando lo borra el cliente (status 3): deja de responder y sale de
     * "Mis agentes", pero sus conversaciones y estadísticas se guardan y se puede restaurar.
     */
    public function destroy(Request $request, string $public_key): JsonResponse
    {
        $data = $request->validate(
            ['reason' => 'required|string|min:5|max:500'],
            ['reason.*' => 'Escribe el motivo, de entre 5 y 500 caracteres.']
        );

        $chatbot = $this->findChatbot($public_key);
        if ($chatbot instanceof JsonResponse) {
            return $chatbot;
        }

        $before = $chatbot->only('status');
        $chatbot->update(['status' => self::DELETED]);

        AdminLog::record('agente.eliminar', $this->target($chatbot) + ['motivo' => $data['reason']], AdminLog::diff($before, ['status' => self::DELETED]));
        Notifier::agentChanged($chatbot, 'deleted', $request->user());

        return response()->json(['message' => 'Agente eliminado', 'eliminado' => true]);
    }

    /** Devuelve un agente eliminado a "Mis agentes", con el estado de activación que tenía. */
    public function restore(Request $request, string $public_key): JsonResponse
    {
        $chatbot = Chatbots::where('public_key', $public_key)->where('status', self::DELETED)->first();
        if (!$chatbot) {
            return response()->json(['message' => 'Este agente no está eliminado o ya no existe.'], 404);
        }

        $chatbot->update(['status' => 1]);

        AdminLog::record('agente.restaurar', $this->target($chatbot), ['status' => ['antes' => self::DELETED, 'despues' => 1]]);
        Notifier::agentChanged($chatbot, 'restored', $request->user());

        return response()->json(['message' => 'Agente restaurado', 'eliminado' => false, 'Status' => $chatbot->estadoActivacion]);
    }

    /** Errores más recientes de un agente, con el detalle técnico para diagnosticarlos. */
    public function errors(Request $request, string $public_key): JsonResponse
    {
        $validated = $request->validate(['limit' => 'nullable|integer|min:1|max:100']);

        $chatbot = $this->findChatbot($public_key);
        if ($chatbot instanceof JsonResponse) {
            return $chatbot;
        }

        $query = chatbot_usage_logs::forChatbot($chatbot->id)->eventType(chatbot_usage_logs::EVENT_ERROR);

        $errors = (clone $query)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit((int) ($validated['limit'] ?? 20))
            ->get()
            ->map(fn ($log) => [
                'id' => $log->id,
                'created_at' => $log->created_at?->format('Y-m-d H:i:s'),
                'session_id' => $log->session_id,
                'source' => $log->source_domain,
                'input' => is_string($log->input) ? mb_convert_encoding($log->input, 'UTF-8', 'UTF-8') : null,
                'error' => $log->errorDetail(withStack: true),
            ]);

        return response()->json([
            'success' => true,
            'total' => (clone $query)->count(),
            'last_7_days' => (clone $query)->where('created_at', '>=', now()->subDays(7))->count(),
            'errors' => $errors,
        ]);
    }

    private function findChatbot(string $public_key): Chatbots|JsonResponse
    {
        // status 3 = eliminado por el cliente.
        $chatbot = Chatbots::where('public_key', $public_key)
            ->where(fn ($q) => $q->whereNull('status')->orWhere('status', '!=', 3))
            ->first();

        return $chatbot ?? response()->json(['message' => 'Agente no encontrado'], 404);
    }

    private function withOwner(Chatbots $chatbot): array
    {
        $owner = $chatbot->user()->select('id', 'name', 'email')->first();

        return array_merge($chatbot->toArray(), [
            'owner' => $owner ? $owner->only(['id', 'name', 'email']) : null,
        ]);
    }

    private function target(Chatbots $chatbot): array
    {
        $owner = $chatbot->user()->select('id', 'name', 'email')->first();

        return [
            'tipo' => 'agente',
            'id' => $chatbot->id,
            'public_key' => $chatbot->public_key,
            'nombre' => $chatbot->nombre,
            'cliente' => $owner ? $owner->only(['id', 'name', 'email']) : null,
        ];
    }
}
