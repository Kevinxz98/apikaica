<?php

namespace App\Http\Controllers;

use App\Mail\PanelNotificationMessage;
use App\Models\PanelNotification;
use App\Models\User;
use App\Support\AdminLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;

/** Avisos que un administrador escribe a uno o a todos los clientes. */
class AdminNotificationController extends Controller
{
    /** Páginas a las que puede llevar un aviso. */
    private const LINKS = ['/agents/my-agents', '/agents/view-agents', '/pages/profile-settings'];

    /** Avisos escritos a este cliente, para saber si ya los leyó. No incluye los automáticos. */
    public function index(int $id): JsonResponse
    {
        if (!User::whereKey($id)->exists()) {
            return response()->json(['message' => 'Cliente no encontrado'], 404);
        }

        return response()->json([
            'items' => PanelNotification::where('user_id', $id)->whereIn('type', ['message', 'broadcast'])
                ->orderByDesc('id')->limit(10)->get(),
        ]);
    }

    public function send(Request $request, int $id): JsonResponse
    {
        $client = User::find($id);
        if (!$client) {
            return response()->json(['message' => 'Cliente no encontrado'], 404);
        }

        $data = $this->validated($request, ['email' => 'sometimes|boolean']);

        $notification = PanelNotification::create([
            'user_id' => $client->id,
            'type' => 'message',
            'title' => $data['title'],
            'body' => $data['body'],
            'link' => $data['link'] ?? null,
            'sender_id' => $request->user()->id,
        ]);

        $email = null;
        if ($data['email'] ?? false) {
            $email = $this->email($client, $notification);
        }

        AdminLog::record('cliente.notificar', [
            'tipo' => 'cliente',
            'id' => $client->id,
            'nombre' => $client->name,
            'email' => $client->email,
            'titulo' => $data['title'],
            'mensaje' => $data['body'],
            'correo' => $email,
        ]);

        // email: null = no se pidió; sent, failed o disabled (el cliente apagó los correos).
        return response()->json(['success' => true, 'email' => $email, 'notification' => $notification->fresh()], 201);
    }

    /** El mismo aviso para todas las cuentas que no son de administrador. Solo campanita. */
    public function broadcast(Request $request): JsonResponse
    {
        $data = $this->validated($request);
        $now = now();
        $total = 0;

        DB::transaction(function () use ($data, $request, $now, &$total) {
            User::whereDoesntHave('roles', fn ($q) => $q->where('name', 'admin'))->select('id')->chunkById(500, function ($clients) use ($data, $request, $now, &$total) {
                PanelNotification::insert($clients->map(fn ($c) => [
                    'user_id' => $c->id,
                    'type' => 'broadcast',
                    'title' => $data['title'],
                    'body' => $data['body'],
                    'link' => $data['link'] ?? null,
                    'sender_id' => $request->user()->id,
                    'created_at' => $now,
                ])->all());
                $total += $clients->count();
            });
        });

        AdminLog::record('clientes.notificar_todos', [
            'tipo' => 'clientes',
            'titulo' => $data['title'],
            'mensaje' => $data['body'],
            'total' => $total,
        ]);

        return response()->json(['success' => true, 'total' => $total], 201);
    }

    private function validated(Request $request, array $extra = []): array
    {
        return $request->validate([
            'title' => 'required|string|min:3|max:120',
            'body' => 'required|string|min:3|max:1000',
            'link' => ['nullable', 'string', Rule::in(self::LINKS)],
        ] + $extra, [
            'title.*' => 'Escribe un título de entre 3 y 120 caracteres.',
            'body.*' => 'Escribe un mensaje de entre 3 y 1000 caracteres.',
            'link.*' => 'Elige una de las páginas de la lista.',
        ]);
    }

    private function email(User $client, PanelNotification $notification): string
    {
        if (!($client->profile?->email_notifications ?? true)) {
            return 'disabled';
        }

        try {
            Mail::to($client->email)->send(new PanelNotificationMessage(
                $notification->title,
                $notification->body,
                rtrim(config('app.panel_url'), '/') . ($notification->link ?? '/dashboards')
            ));
            $notification->update(['emailed' => true]);

            return 'sent';
        } catch (\Throwable $e) {
            Log::error('No se pudo enviar un aviso por correo', ['user_id' => $client->id, 'error' => $e->getMessage()]);

            return 'failed';
        }
    }
}
