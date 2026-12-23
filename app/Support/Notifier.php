<?php

namespace App\Support;

use App\Models\chatbot_usage_logs;
use App\Models\Chatbots;
use App\Models\PanelNotification;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Avisos automáticos de la campanita del panel.
 *
 * Nunca lanza errores: si un aviso no se puede guardar, lo que lo originó (un registro, un
 * cambio de contraseña...) debe terminar igual.
 */
class Notifier
{
    /** Fallos de un agente en 24 horas a partir de los que se avisa a su dueño. */
    public const ERROR_THRESHOLD = 5;

    private const MY_AGENTS = '/agents/my-agents';
    private const SETTINGS = '/pages/profile-settings';

    /** Cuenta nueva: bienvenida para el cliente y aviso para los administradores. */
    public static function registered(User $user, string $via = 'correo'): void
    {
        self::optional($user, 'welcome', '¡Te damos la bienvenida a Kaica!',
            'Elige tu primer agente, cuéntale sobre tu empresa y ponlo a atender a tus clientes.', '/agents/view-agents');

        self::admins('new_client', 'Cliente nuevo',
            "{$user->name} ({$user->email}) se registró con $via.", "/clients/view-single-client/{$user->id}");
    }

    public static function bugReported(User $user, string $service): void
    {
        self::admins('bug_report', 'Fallo reportado',
            "{$user->name} ({$user->email}) reportó un fallo en $service. El detalle está en tu correo.", "/clients/view-single-client/{$user->id}");
    }

    /** Cambio que hizo un administrador en el agente de un cliente. */
    public static function agentChanged(Chatbots $agent, string $change, ?User $actor): void
    {
        $owner = $agent->user;
        if (!$owner || $actor?->is($owner)) {
            return;
        }

        [$title, $body] = match ($change) {
            'edited' => ['Actualizamos tu agente', "El equipo de Kaica cambió la configuración de {$agent->nombre}. Revísala cuando quieras."],
            'activated' => ['Tu agente está activo', "El equipo de Kaica activó a {$agent->nombre}. Ya puede responder."],
            'deactivated' => ['Tu agente está inactivo', "El equipo de Kaica desactivó a {$agent->nombre}. No responderá hasta que se vuelva a activar."],
            'deleted' => ['Eliminamos tu agente', "El equipo de Kaica eliminó a {$agent->nombre}. Ya no responde; si fue un error, escríbenos."],
            'restored' => ['Restauramos tu agente', "{$agent->nombre} volvió a \"Mis agentes\"."],
        };

        self::optional($owner, 'agent', $title, $body, self::MY_AGENTS);
    }

    public static function passwordChanged(User $user): void
    {
        self::create($user, 'security', 'Tu contraseña cambió',
            'Si no fuiste tú, crea otra enseguida con "¿Olvidaste tu contraseña?" y escríbenos.', self::SETTINGS);
    }

    public static function emailChanged(User $user): void
    {
        self::create($user, 'security', 'Tu correo de acceso cambió',
            "Ahora entras a Kaica con {$user->email}. Si no lo pediste, escríbenos.", self::SETTINGS);
    }

    public static function socialLinked(User $user, string $provider): void
    {
        $name = $provider === 'github' ? 'GitHub' : 'Google';
        self::create($user, 'security', "Ya puedes entrar con $name",
            "Se unió una cuenta de $name a la tuya. Si no fuiste tú, escríbenos.", self::SETTINGS);
    }

    /**
     * Avisa al dueño de los agentes que acumulan fallos, como máximo una vez al día por agente.
     * Los fallos los guarda el bot directamente en la base, así que se revisan al consultar la campanita.
     */
    public static function checkAgentErrors(User $user): void
    {
        self::safely(function () use ($user) {
            // Una revisión cada 10 minutos por persona, aunque tenga varias pestañas abiertas.
            if (!Cache::add("notifier:errors:{$user->id}", 1, now()->addMinutes(10)) || !self::allowsPanel($user)) {
                return;
            }

            $agents = Chatbots::where('user_id', $user->id)->where('status', 1)->get(['id', 'nombre', 'public_key'])->keyBy('id');
            if ($agents->isEmpty()) {
                return;
            }

            $failures = chatbot_usage_logs::whereIn('chatbot_id', $agents->keys())
                ->eventType(chatbot_usage_logs::EVENT_ERROR)
                ->where('created_at', '>=', now()->subDay())
                ->selectRaw('chatbot_id, COUNT(*) as total')
                ->groupBy('chatbot_id')
                ->havingRaw('COUNT(*) >= ?', [self::ERROR_THRESHOLD])
                ->pluck('total', 'chatbot_id');

            foreach ($failures as $id => $total) {
                $agent = $agents[$id];
                $link = self::MY_AGENTS . "/{$agent->public_key}/statistics";
                $recent = PanelNotification::where('user_id', $user->id)->where('type', 'agent_errors')->where('link', $link)
                    ->where('created_at', '>=', now()->subDay())->exists();

                if (!$recent) {
                    self::create($user, 'agent_errors', 'Tu agente tuvo fallos',
                        "{$agent->nombre} no pudo responder $total mensajes en las últimas 24 horas. Revisa sus estadísticas o reporta el fallo.", $link);
                }
            }
        });
    }

    /** Aviso que la persona puede apagar en "Editar perfil" (Dentro del panel). */
    private static function optional(User $user, string $type, string $title, string $body, string $link): void
    {
        self::safely(fn () => self::allowsPanel($user) && self::create($user, $type, $title, $body, $link));
    }

    private static function admins(string $type, string $title, string $body, string $link): void
    {
        self::safely(fn () => User::role('admin')->get()->each(fn (User $admin) => self::optional($admin, $type, $title, $body, $link)));
    }

    private static function allowsPanel(User $user): bool
    {
        return $user->profile?->in_app_notifications ?? true;
    }

    private static function create(User $user, string $type, string $title, string $body, string $link): void
    {
        self::safely(fn () => PanelNotification::create([
            'user_id' => $user->id,
            'type' => $type,
            'title' => Str::limit($title, 117),
            'body' => Str::limit($body, 997),
            'link' => $link,
        ]));
    }

    private static function safely(callable $action): void
    {
        try {
            $action();
        } catch (\Throwable $e) {
            Log::error('No se pudo crear un aviso del panel', ['error' => $e->getMessage()]);
        }
    }
}
