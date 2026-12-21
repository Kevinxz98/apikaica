<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Chatbots;
use App\Models\Services;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * Validación y guardado de agentes, compartidos por el panel del cliente
 * (ChatbotController) y por el del administrador (AdminAgentController).
 */
trait ManagesChatbots
{
    /** Estado que muestra el wizard → estado guardado. */
    private array $statusMap = [
        'Activar' => 'Activo',
        'Solo guardar' => 'Guardado',
        'Guardar como borrador' => 'Borrador',
    ];

    protected function chatbotRules(): array
    {
        return [
            'nombre' => 'sometimes|string|max:100',
            'categoria' => 'sometimes|string|in:Ventas,Soporte,Reservas,Educación,Servicios profesionales,Otro',
            'idioma' => 'sometimes|string|in:es,en,fr,de,pt,it',
            'avatar' => 'nullable|sometimes|image|mimes:jpg,jpeg,png,gif|max:2048',
            'estilo' => 'sometimes|string|in:Formal,Casual,Divertido,Profesional,Educativo',
            'nivelTecnico' => 'sometimes|integer|min:0|max:100',
            'usoEmojis' => 'sometimes|string|in:Sí,No,Que los decida según contexto',
            'nombreEmpresa' => 'sometimes|string|max:150',
            'sitioWeb' => 'nullable|sometimes|url|max:255',
            'descripcionEmpresa' => 'sometimes|string|max:1000',
            'horarioAtencion' => 'nullable|sometimes|string|max:200',
            'informacionAdicional' => 'nullable|sometimes|string|max:500',
            'mensajeBienvenida' => 'sometimes|string|max:250',
            'mensajeNoDisponible' => 'sometimes|string|max:200',
            'mensajeAusencia' => 'sometimes|string|max:200',
            'respuestasRapidas' => 'nullable|sometimes|array',
            'respuestasRapidas.*' => 'string|max:1000',
            'color' => 'sometimes|string|regex:/^#[0-9A-F]{6}$/i',
            'posicion' => 'sometimes|string|in:bottom-right,bottom-left,top-right,top-left',
            'mostrarAvatar' => 'sometimes|boolean',
            'sonidoNotificacion' => 'sometimes|boolean',
            'tamanoWidget' => 'nullable|sometimes|string|in:pequeño,mediano,grande',
            'objetivoPrincipal' => 'sometimes|string|in:Generar ventas,Atender clientes,Reservas / agendamiento,Información rápida,FAQ,Todos los anteriores',
            'preguntasFrecuentes' => 'nullable|sometimes|string|max:1000',
            'temasExcluidos' => 'nullable|sometimes|string|max:500',
            'datosCapturar' => 'nullable|sometimes|array',
            'datosCapturar.*' => 'string|in:Nombre,Teléfono,Email,Otro campo',
            'estadoActivacion' => 'sometimes|string|in:Activar,Solo guardar,Guardar como borrador',
        ];
    }

    /** respuestasRapidas llega como JSON dentro del FormData. */
    protected function decodeQuickReplies(Request $request): void
    {
        if ($request->has('respuestasRapidas') && is_string($request->respuestasRapidas)) {
            $request->merge([
                'respuestasRapidas' => json_decode($request->respuestasRapidas, true),
            ]);
        }
    }

    protected function mapStatus(?string $estado): string
    {
        return $this->statusMap[$estado ?? ''] ?? 'Borrador';
    }

    /**
     * Valida y guarda los cambios de un agente existente. El canal no cambia: solo sus ajustes.
     */
    protected function applyChatbotUpdate(Request $request, Chatbots $chatbot): Chatbots
    {
        $this->decodeQuickReplies($request);
        $validated = $request->validate($this->chatbotRules());

        if ($request->hasFile('avatar')) {
            if ($chatbot->avatar && Storage::disk('public')->exists($chatbot->avatar)) {
                Storage::disk('public')->delete($chatbot->avatar);
            }
            $validated['avatar'] = $request->file('avatar')->store('chatbots', 'public');
        } else {
            unset($validated['avatar']);
        }

        // Si no se envía el estado, se deja el que tenía.
        if (array_key_exists('estadoActivacion', $validated)) {
            $validated['estadoActivacion'] = $this->mapStatus($validated['estadoActivacion']);
        }

        $validated = array_merge(
            $validated,
            $this->channelFields($request, $chatbot->channel ?? 'web', false)
        );

        $chatbot->update($validated);

        return $chatbot;
    }

    /**
     * Servicio, canal y ajustes propios del canal que envía el wizard.
     * channel_config llega como JSON en el FormData.
     *
     * @param string|null $channel Canal fijo (al editar); null = el del servicio.
     */
    protected function channelFields(Request $request, ?string $channel = null, bool $withService = true): array
    {
        if ($request->has('channel_config') && is_string($request->channel_config)) {
            $request->merge(['channel_config' => json_decode($request->channel_config, true) ?: []]);
        }

        $fields = [];

        if ($withService) {
            $request->validate([
                'service_slug' => 'nullable|string|exists:services,slug',
            ], [
                'service_slug.exists' => 'El tipo de agente que intentas contratar no existe.',
            ]);

            $service = $request->filled('service_slug')
                ? Services::where('slug', $request->service_slug)->first()
                : null;

            $fields['service_id'] = $service?->id;
            $channel = $service?->channel ?? 'web';
            $fields['channel'] = $channel;
        }

        $rules = match ($channel) {
            'whatsapp' => [
                'channel_config.telefono' => ['required', 'string', 'max:30', 'regex:/^\+?[0-9 ]{7,20}$/'],
                'channel_config.nombreVisible' => 'nullable|string|max:60',
                'channel_config.respuestaFueraHorario' => 'boolean',
                'channel_config.derivarHumano' => 'boolean',
                'channel_config.telefonoDerivacion' => ['nullable', 'string', 'max:30', 'regex:/^\+?[0-9 ]{7,20}$/'],
            ],
            'voice' => [
                'channel_config.voz' => 'required|in:femenina,masculina',
                'channel_config.velocidad' => 'required|numeric|between:0.75,1.25',
                'channel_config.saludoLlamada' => 'nullable|string|max:250',
                'channel_config.transferirA' => ['nullable', 'string', 'max:30', 'regex:/^\+?[0-9 ]{7,20}$/'],
                'channel_config.grabarLlamadas' => 'boolean',
            ],
            default => [],
        };

        if ($rules) {
            $validated = $request->validate($rules, [
                'channel_config.telefono.required' => 'Indica el número de WhatsApp del negocio.',
                'channel_config.voz.required' => 'Elige el tipo de voz del agente.',
                'channel_config.*.regex' => 'El número de teléfono no es válido. Usa solo números, con el indicativo del país.',
            ]);
            $fields['channel_config'] = $validated['channel_config'] ?? [];
        } elseif ($request->has('channel_config')) {
            $fields['channel_config'] = null;
        }

        return $fields;
    }
}
