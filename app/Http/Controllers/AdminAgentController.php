<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ManagesChatbots;
use App\Models\Chatbots;
use App\Support\AdminLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Agentes de los clientes, gestionados desde el panel de administración.
 * Cada cambio queda en storage/logs-admin (ver App\Support\AdminLog).
 */
class AdminAgentController extends Controller
{
    use ManagesChatbots;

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
        }

        return response()->json([
            'message' => $changes ? 'Agente actualizado correctamente' : 'No había cambios que guardar',
            'changed' => array_keys($changes),
            'data' => $this->withOwner($chatbot->fresh()),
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
