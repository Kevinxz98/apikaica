<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class ContactMessage extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param array{name:string,email:string,phone:?string,company:?string,subject:string,message:string} $data
     */
    public function __construct(public array $data)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            // Al pulsar "Responder" en el correo, se responde a la persona que escribió.
            replyTo: [new Address($this->data['email'], $this->data['name'])],
            subject: 'Nuevo contacto desde kaica.co: ' . $this->data['subject'],
        );
    }

    public function content(): Content
    {
        return new Content(view: 'emails.contact');
    }
}
