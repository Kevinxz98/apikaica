<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class ResetPasswordMessage extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public string $link, public int $minutes)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Crea una contraseña nueva en Kaica');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.reset-password', text: 'emails.reset-password-text');
    }
}
