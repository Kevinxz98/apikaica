<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class VerifyEmailMessage extends Mailable
{
    use Queueable, SerializesModels;

    public string $greeting;

    public function __construct(string $userName, public string $link, public int $hours)
    {
        // El nombre lo escribe quien se registra: si no parece un nombre no se incluye,
        // para que nadie use este correo para mandar publicidad o enlaces a terceros.
        $isName = preg_match("/^[\pL\pM' -]{2,40}$/u", $userName) === 1;
        $this->greeting = $isName ? "Hola, {$userName}:" : 'Hola:';
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Confirma tu correo en Kaica');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.verify-email', text: 'emails.verify-email-text');
    }
}
