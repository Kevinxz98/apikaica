<?php

namespace App\Http\Controllers;

use App\Models\PanelNotification;
use App\Support\Impersonation;
use App\Support\Notifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Campanita del panel: avisos de la persona con sesión. */
class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'limit' => 'nullable|integer|min:1|max:50',
            'before' => 'nullable|integer|min:1',
        ]);
        $user = $request->user();
        $limit = (int) ($data['limit'] ?? 10);

        if (!Impersonation::isActive($user)) {
            Notifier::checkAgentErrors($user);
        }

        $items = PanelNotification::where('user_id', $user->id)
            ->when($data['before'] ?? null, fn ($q, $id) => $q->where('id', '<', $id))
            ->orderByDesc('id')
            ->limit($limit + 1)
            ->get();

        return response()->json([
            'items' => $items->take($limit)->values(),
            'has_more' => $items->count() > $limit,
            'unread' => PanelNotification::where('user_id', $user->id)->whereNull('read_at')->count(),
        ]);
    }

    public function read(Request $request, int $id): JsonResponse
    {
        $notification = PanelNotification::where('user_id', $request->user()->id)->find($id);
        if (!$notification) {
            return response()->json(['message' => 'Aviso no encontrado'], 404);
        }
        if (!$notification->read_at) {
            $notification->update(['read_at' => now()]);
        }

        return response()->json(['success' => true]);
    }

    /** Marca los que la persona ya podía ver; uno que llegue en ese momento sigue sin leer. */
    public function readAll(Request $request): JsonResponse
    {
        $data = $request->validate(['up_to' => 'required|integer|min:1']);

        PanelNotification::where('user_id', $request->user()->id)->where('id', '<=', $data['up_to'])
            ->whereNull('read_at')->update(['read_at' => now()]);

        return response()->json(['success' => true]);
    }
}
