<?php

namespace App\Support;

use App\Models\DeletedClient;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Elimina a un cliente con todos sus datos y deja una constancia en `deleted_clients`.
 *
 * La constancia guarda quién fue, qué agentes tuvo y cuánto los usó.
 * No guarda el contenido de las conversaciones, la configuración de los agentes ni contraseñas.
 */
class ClientEraser
{
    /** Tablas con archivos subidos: [tabla, columna]. */
    private const FILE_COLUMNS = [
        ['chatbots', 'avatar'],
        ['chatbot_instances', 'avatar'],
        ['user_profiles', 'profile_image'],
        ['user_profiles', 'profile_image_bg'],
    ];

    public static function erase(User $client, User $admin, string $reason, ?string $ip): DeletedClient
    {
        [$record, $files] = DB::transaction(function () use ($client, $admin, $reason, $ip) {
            $client = User::with('profile')->lockForUpdate()->findOrFail($client->id);
            $files = self::files($client->id);

            // Primero la constancia: si no se puede guardar, no se borra nada.
            $record = self::record($client, $admin, $reason, $ip);
            self::deleteData($client);

            return [$record, $files];
        });

        self::deleteFiles($files);

        return $record;
    }

    private static function record(User $client, User $admin, string $reason, ?string $ip): DeletedClient
    {
        $agents = DB::table('chatbots')->where('user_id', $client->id)->orderBy('id')->get()
            ->map(function ($agent) {
                $logs = DB::table('chatbot_usage_logs')->where('chatbot_id', $agent->id);
                $usage = (clone $logs)->selectRaw(
                    'COUNT(DISTINCT session_id) AS conversations, COALESCE(SUM(tokens_used), 0) AS tokens, '
                    . 'MIN(created_at) AS first_use, MAX(created_at) AS last_use'
                )->first();

                return [
                    'id' => $agent->id,
                    'nombre' => $agent->nombre,
                    'categoria' => $agent->categoria,
                    'canal' => $agent->channel,
                    'empresa' => $agent->nombreEmpresa,
                    'sitio_web' => $agent->sitioWeb,
                    'estado' => $agent->estadoActivacion,
                    'eliminado_por_el_cliente' => (int) $agent->status !== 1,
                    'creado' => $agent->created_at,
                    'conversaciones' => (int) $usage->conversations,
                    'eventos' => (clone $logs)->selectRaw('event_type, COUNT(*) AS total')
                        ->groupBy('event_type')->pluck('total', 'event_type')->map(fn ($n) => (int) $n)->all(),
                    'tokens' => (int) $usage->tokens,
                    'primer_uso' => $usage->first_use,
                    'ultimo_uso' => $usage->last_use,
                    'dominios' => (clone $logs)->whereNotNull('source_domain')->distinct()
                        ->limit(20)->pluck('source_domain')->all(),
                ];
            });

        $lastAccess = DB::table('personal_access_tokens')
            ->where('tokenable_type', $client->getMorphClass())->where('tokenable_id', $client->id)
            ->max('last_used_at');

        return DeletedClient::create([
            'original_user_id' => $client->id,
            'name' => $client->name,
            'email' => $client->email,
            'phone_number' => $client->profile?->phone_number,
            'registered_at' => $client->created_at,
            'email_verified_at' => $client->email_verified_at,
            'last_activity_at' => collect([$lastAccess, $agents->max('ultimo_uso')])->filter()->max(),
            'agents_count' => $agents->count(),
            'conversations_count' => $agents->sum('conversaciones'),
            'tokens_used' => $agents->sum('tokens'),
            'summary' => [
                'agentes' => $agents->all(),
                'fallos_reportados' => DB::table('reported_bugs')->where('user_id', $client->id)->count(),
            ],
            'reason' => $reason,
            'deleted_by_id' => $admin->id,
            'deleted_by_name' => $admin->name,
            'deleted_by_email' => $admin->email,
            'deleted_from_ip' => $ip,
            'deleted_at' => now(),
        ]);
    }

    private static function deleteData(User $client): void
    {
        $agentIds = DB::table('chatbots')->where('user_id', $client->id)->pluck('id');

        // Tablas sin clave foránea a la cuenta: no se borran en cascada.
        if (Schema::hasTable('chatbot_sessions')) {
            DB::table('chatbot_sessions')->whereIn('chatbot_id', $agentIds)->delete();
        }
        if (Schema::hasTable('sessions')) {
            DB::table('sessions')->where('user_id', $client->id)->delete();
        }
        if (Schema::hasTable('social_accounts')) {
            DB::table('social_accounts')->where('user_id', $client->id)->delete();
        }
        if (Schema::hasTable('panel_notifications')) {
            DB::table('panel_notifications')->where('user_id', $client->id)->delete();
        }
        DB::table('password_reset_tokens')->where('email', $client->email)->delete();
        $client->tokens()->delete();

        // Lo demás se borra también a mano, por si en el servidor falta alguna clave foránea.
        DB::table('reported_bugs')->where('user_id', $client->id)->orWhereIn('chatbot_id', $agentIds)->delete();
        DB::table('chatbot_usage_logs')->whereIn('chatbot_id', $agentIds)->delete();
        DB::table('chatbot_stats')->whereIn('chatbot_id', $agentIds)->delete();
        DB::table('chatbot_instances')->where('user_id', $client->id)->delete();
        DB::table('chatbots')->where('user_id', $client->id)->delete();
        DB::table('user_profiles')->where('user_id', $client->id)->delete();

        // Quita también sus roles y permisos.
        $client->delete();
    }

    /** Archivos subidos por el cliente. */
    private static function files(int $userId): array
    {
        return collect(self::FILE_COLUMNS)
            ->flatMap(fn ($c) => DB::table($c[0])->where('user_id', $userId)->whereNotNull($c[1])->pluck($c[1]))
            // Solo lo que subió a sus carpetas: los avatares también pueden ser enlaces o imágenes del panel.
            ->filter(fn ($path) => preg_match('#^(chatbots|profiles)/[^/\\\\]+$#', $path))
            ->unique()->values()->all();
    }

    private static function deleteFiles(array $files): void
    {
        foreach ($files as $path) {
            try {
                $inUse = collect(self::FILE_COLUMNS)
                    ->contains(fn ($c) => DB::table($c[0])->where($c[1], $path)->exists());
                if (!$inUse) {
                    Storage::disk('public')->delete($path);
                }
            } catch (\Throwable $e) {
                // La cuenta ya está eliminada; queda anotado para borrar el archivo a mano.
                Log::warning('No se pudo borrar un archivo de un cliente eliminado', [
                    'archivo' => $path,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }
}
