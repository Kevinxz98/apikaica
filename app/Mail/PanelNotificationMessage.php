<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Copia por correo de un aviso que un administrador escribió a un cliente. */
class PanelNotificationMessage extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public string $title, public string $body, public string $link)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->title);
    }

    public function content(): Content
    {
        return new Content(view: 'emails.panel-notification', text: 'emails.panel-notification-text');
    }
}
