<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Support\Facades\DB;
class chatbot_usage_logs extends Model
{
    use HasFactory;

    public const EVENT_ERROR = 'error';

    /** Lo que se muestra en lugar del texto técnico de un error. */
    public const ERROR_NOTICE = 'El agente no pudo responder este mensaje por un fallo técnico.';

    protected $fillable = [
        'chatbot_id',
        'session_id',     
        'ip_address',     
        'user_agent',     
        'metadata',       
        'event_type',
        'input',
        'output',
        'tokens_used',
        'source_domain',
    ];

     protected $casts = [
        'metadata' => 'array',
        'created_at' => 'datetime',
        'updated_at' => 'datetime',
    ];

    public function chatbot()
    {
        return $this->belongsTo(Chatbots::class);
    }

    public function scopeForSession($query, $sessionId)
    {
        return $query->where('session_id', $sessionId);
    }

    public function scopeEventType($query, $eventType)
    {
        return $query->where('event_type', $eventType);
    }

    public function scopeForChatbot($query, $chatbotId)
    {
        return $query->where('chatbot_id', $chatbotId);
    }

    public function scopeBetweenDates($query, $startDate, $endDate)
    {
        return $query->whereBetween('created_at', [$startDate, $endDate]);
    }

    /**
     * Detalle técnico de un error. Solo para administradores: nunca enviarlo a un cliente.
     */
    public function errorDetail(bool $withStack = false): array
    {
        $metadata = is_array($this->metadata) ? $this->metadata : [];

        $detail = [
            'message' => self::cleanTechnicalText($this->output) ?: 'Sin detalle',
            'type' => self::cleanTechnicalText($metadata['error_type'] ?? null),
        ];

        if ($withStack) {
            $detail['stack'] = self::cleanTechnicalText($metadata['error_stack'] ?? null);
        }

        return $detail;
    }

    /** Texto UTF-8 válido y sin claves de API que el proveedor pueda repetir en el error. */
    private static function cleanTechnicalText($value): ?string
    {
        if (!is_string($value) || $value === '') {
            return null;
        }

        $value = mb_convert_encoding($value, 'UTF-8', 'UTF-8');

        return preg_replace('/\bsk-[\w*\-]{6,}/', 'sk-[oculta]', $value);
    }

    public function scopeWithConversations($query, $chatbotId = null)
    {
        $query = $query->select([
                'session_id',
                DB::raw('MIN(created_at) as conversation_start'),
                DB::raw('MAX(created_at) as conversation_end'),
                DB::raw('COUNT(*) as message_count'),
                DB::raw('MAX(source_domain) as source'),
                DB::raw('MAX(ip_address) as ip'),
                DB::raw('GROUP_CONCAT(CONCAT("[Usuario]: ", input) ORDER BY created_at SEPARATOR "\n") as user_messages'),
                DB::raw('SUM(event_type = "error") as error_count'),
            ])
            // El texto técnico de un error no debe llegar a la vista previa.
            ->selectRaw(
                'GROUP_CONCAT(CONCAT("[Chatbot]: ", CASE WHEN event_type = "error" THEN ? ELSE output END) ORDER BY created_at, id SEPARATOR "\n") as bot_messages',
                [self::ERROR_NOTICE]
            )
            ->groupBy('session_id')
            ->orderBy('conversation_end', 'DESC');

        if ($chatbotId) {
            $query->where('chatbot_id', $chatbotId);
        }

        return $query;
    }
}
