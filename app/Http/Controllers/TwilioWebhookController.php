<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class TwilioWebhookController extends Controller
{
    public function handle(Request $request)
    {
        Log::channel('twilio')->info('Incoming Twilio webhook', [
            'payload' => $request->all()
        ]);

        $from = $request->input('From'); 
        $to = $request->input('To');
        $body = $request->input('Body');
        $messageSid = $request->input('MessageSid');

        return response()->json(['status' => 'received']);
    }
}
