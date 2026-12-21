<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;

/**
 * Registro de lo que hacen los administradores sobre las cuentas de los clientes.
 *
 * Se guarda en storage/logs-admin/AAAA-MM-DD.log, una línea JSON por cambio.
 * No va a la base de datos y no es público (storage/ no se sirve por la web).
 */
class AdminLog
{
    /** Campos que no tiene sentido guardar en el registro. */
    private const IGNORED = ['updated_at', 'created_at'];

    /** Textos largos: se recortan para que el registro siga siendo legible. */
    private const MAX_TEXT = 300;

    /**
     * @param string     $action  Qué se hizo, p. ej. "agente.editar".
     * @param array      $target  A qué se le hizo: tipo, id, nombre, dueño...
     * @param array      $changes ['campo' => ['antes' => ..., 'despues' => ...]]
     * @param User|null  $actor   Quién lo hizo, si no es el usuario de la sesión (p. ej. al terminar una suplantación).
     */
    public static function record(string $action, array $target, array $changes = [], ?User $actor = null): void
    {
        $admin = $actor ?? Auth::user();

        $entry = [
            'fecha' => now()->toIso8601String(),
            'accion' => $action,
            'admin' => $admin ? [
                'id' => $admin->id,
                'nombre' => $admin->name,
                'email' => $admin->email,
            ] : null,
            'ip' => request()?->ip(),
            'objetivo' => $target,
            'cambios' => $changes,
        ];

        try {
            $dir = storage_path('logs-admin');
            File::ensureDirectoryExists($dir, 0755);
            File::append(
                $dir . DIRECTORY_SEPARATOR . now()->format('Y-m-d') . '.log',
                json_encode($entry, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL,
                true
            );
        } catch (\Throwable $e) {
            // El registro nunca debe impedir que se guarde el cambio.
            Log::warning('No se pudo escribir el registro de administrador', [
                'error' => $e->getMessage(),
                'entry' => $entry,
            ]);
        }
    }

    /**
     * Diferencias entre los valores de antes y los de después, campo por campo.
     */
    public static function diff(array $before, array $after): array
    {
        $changes = [];

        foreach ($after as $field => $new) {
            if (in_array($field, self::IGNORED, true)) {
                continue;
            }
            $old = $before[$field] ?? null;
            if (self::normalize($old) === self::normalize($new)) {
                continue;
            }
            $changes[$field] = [
                'antes' => self::shorten($old),
                'despues' => self::shorten($new),
            ];
        }

        return $changes;
    }

    private static function normalize(mixed $value): string
    {
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }
        if (is_array($value)) {
            return json_encode($value, JSON_UNESCAPED_UNICODE);
        }
        return (string) ($value ?? '');
    }

    private static function shorten(mixed $value): mixed
    {
        if (is_string($value) && mb_strlen($value) > self::MAX_TEXT) {
            return mb_substr($value, 0, self::MAX_TEXT) . '…';
        }
        return $value;
    }
}
