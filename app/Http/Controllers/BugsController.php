<?php

namespace App\Http\Controllers;

use App\Mail\BugReportMessage;
use App\Models\Services;
use App\Support\Notifier;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class BugsController extends Controller
{
    /**
     * Recibe un reporte de fallo desde el panel (pantalla de agentes) y lo envía por correo.
     * El reporte es sobre un tipo de agente (tabla services), no sobre un chatbot concreto.
     */
    public function newReport(Request $request)
    {
        $validated = $request->validate([
            'service_id'       => 'required|integer|exists:services,id',
            'issueDescription' => 'required|string|max:5000',
            'stepsToReproduce' => 'nullable|string|max:5000',
            'page_url'         => 'nullable|string|max:500',
        ], [
            'issueDescription.required' => 'Cuéntanos qué fallo encontraste.',
            'service_id.exists'         => 'El agente que intentas reportar no existe.',
            '*.max'                     => 'El texto es demasiado largo (máximo :max caracteres).',
        ], [
            'service_id'       => 'agente',
            'issueDescription' => 'descripción del fallo',
            'stepsToReproduce' => 'pasos para reproducir',
        ]);

        $user = $request->user();
        $service = Services::find($validated['service_id']);

        $data = [
            'user_id'          => $user->id,
            'name'             => $user->name,
            'email'            => $user->email,
            'service_id'       => $service->id,
            'service_name'     => $service->name,
            'issueDescription' => $validated['issueDescription'],
            'stepsToReproduce' => $validated['stepsToReproduce'] ?? null,
            'page_url'         => $validated['page_url'] ?? null,
            'user_agent'       => substr((string) $request->userAgent(), 0, 300),
            'sent_at'          => now()->format('d/m/Y H:i'),
        ];

        try {
            Mail::to(config('mail.contact_to'))->send(new BugReportMessage($data));
        } catch (\Throwable $e) {
            Log::error('Error enviando reporte de fallo', ['error' => $e->getMessage(), 'data' => $data]);

            return response()->json([
                'message' => 'No pudimos enviar tu reporte en este momento. Intenta de nuevo más tarde.',
            ], 500);
        }

        Notifier::bugReported($user, $service->name);

        return response()->json(['message' => 'Reporte enviado correctamente'], 201);
    }
}
