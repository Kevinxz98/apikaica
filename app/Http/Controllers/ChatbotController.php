<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ManagesChatbots;
use App\Models\Chatbots;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Auth;


class ChatbotController extends Controller
{
    use ManagesChatbots;

    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $this->decodeQuickReplies($request);
        $validated = $request->validate($this->chatbotRules());

        if ($request->hasFile('avatar')) {
            $path = $request->file('avatar')->store('chatbots', 'public');
            $validated['avatar'] = $path;
        }

        try {
            $request->validate([
                'sitioWeb' => 'nullable|url|unique:chatbots,sitioWeb',
            ]);
        } catch (ValidationException $e) {
            if (isset($e->errors()['sitioWeb'])) {
                return response()->json([
                    'message' => 'Ya existe un chatbot configurado para este sitio web.'
                ], 409);
            }
            throw $e;
        }

        $validated['estadoActivacion'] = $this->mapStatus($validated['estadoActivacion'] ?? null);

        $validated['user_id'] = Auth::id();

        // Servicio contratado y canal (web, whatsapp, voice).
        $validated = array_merge($validated, $this->channelFields($request));

        $chatbot = Chatbots::create($validated);

        return response()->json([
            'message' => 'Chatbot creado exitosamente',
            'chatbot' => $chatbot
        ]);

    }

    public function myAgents()
    {
        $agentes = Chatbots::where('user_id', Auth::id())
            ->where('status', 1)
            ->orderBy('created_at', 'desc')
            ->get();
        return response()->json($agentes);
    }

    /**
     * Display the specified resource.
     */
    public function show(string $public_key)
    {
        $chatbot = $this->findOwnedChatbot($public_key);
        if ($chatbot instanceof JsonResponse) {
            return $chatbot;
        }

        return response()->json($chatbot);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $public_key)
    {
        $chatbot = $this->findOwnedChatbot($public_key);
        if ($chatbot instanceof JsonResponse) {
            return $chatbot;
        }

        $chatbot = $this->applyChatbotUpdate($request, $chatbot);

        return response()->json([
            'message' => 'Chatbot actualizado correctamente',
            'data' => $chatbot
        ]);
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $public_key)
    {
        $agente = $this->findOwnedChatbot($public_key);
        if ($agente instanceof JsonResponse) {
            return $agente;
        }

        $agente->delete();
        return response()->json(['message' => 'Agente eliminado con éxito']);
    }


    public function delete(string $public_key)
    {
        $agente = $this->findOwnedChatbot($public_key);
        if ($agente instanceof JsonResponse) {
            return $agente;
        }

        $agente->update(['status' => 3]);
        return response()->json(['message' => 'Agente eliminado con éxito']);
    }

    public function toggleStatus(string $public_key, Request $request)
    {
        $validated = $request->validate([
            'estadoActivacion' => 'required|string|in:Activo,Inactivo',
        ], [
            'estadoActivacion.required' => 'Indica si el agente debe quedar Activo o Inactivo.',
            'estadoActivacion.in' => 'El estado debe ser Activo o Inactivo.',
        ]);

        $agente = $this->findOwnedChatbot($public_key);
        if ($agente instanceof JsonResponse) {
            return $agente;
        }

        $agente->update(['estadoActivacion' => $validated['estadoActivacion']]);

        return response()->json([
            'message' => 'Agente editado con éxito',
            'activacion' => $validated['estadoActivacion'],
        ]);

    }

    /**
     * Busca el agente por su clave pública y comprueba que sea del usuario autenticado
     * (o que este sea admin). Devuelve el agente, o una respuesta 404/403 lista para retornar.
     */
    private function findOwnedChatbot(string $public_key): Chatbots|JsonResponse
    {
        $chatbot = Chatbots::where('public_key', $public_key)->first();

        if (!$chatbot) {
            return response()->json(['message' => 'Agente no encontrado'], 404);
        }

        $user = Auth::user();

        if ((int) $chatbot->user_id !== (int) $user->id && !$user->hasRole('admin')) {
            return response()->json(['message' => 'No tienes permiso para gestionar este agente'], 403);
        }

        return $chatbot;
    }
}
