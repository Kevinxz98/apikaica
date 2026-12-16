<?php

namespace App\Http\Controllers;

use App\Mail\ContactMessage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class ContactController extends Controller
{
    /**
     * Recibe el formulario de "Contáctenos" del sitio kaica.co y lo envía por correo.
     */
    public function send(Request $request)
    {
        // Campo trampa: los humanos no lo ven; si viene lleno es un bot.
        if (filled($request->input('website'))) {
            return response()->json(['message' => 'Mensaje enviado correctamente'], 200);
        }

        $data = $request->validate([
            'name'    => 'required|string|max:120',
            'email'   => 'required|email|max:150',
            'phone'   => 'nullable|string|max:40',
            'company' => 'nullable|string|max:120',
            'subject' => 'required|string|max:150',
            'message' => 'required|string|max:3000',
            'consent' => 'accepted',
        ], [], [
            'name'    => 'nombre',
            'email'   => 'correo',
            'phone'   => 'teléfono',
            'company' => 'empresa',
            'subject' => 'asunto',
            'message' => 'mensaje',
            'consent' => 'autorización de datos',
        ]);

        $to = config('mail.contact_to');

        try {
            Mail::to($to)->send(new ContactMessage($data));
        } catch (\Throwable $e) {
            Log::error('Error enviando formulario de contacto', ['error' => $e->getMessage()]);

            return response()->json([
                'message' => 'No pudimos enviar su mensaje en este momento. Intente de nuevo más tarde.',
            ], 500);
        }

        return response()->json(['message' => 'Mensaje enviado correctamente'], 200);
    }
}
