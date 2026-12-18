<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class BugReportMessage extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param array{user_id:int,name:string,email:string,service_id:int,service_name:string,issueDescription:string,stepsToReproduce:?string,page_url:?string,user_agent:string,sent_at:string} $data
     */
    public function __construct(public array $data)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            // Al pulsar "Responder" en el correo, se responde al usuario que reportó.
            replyTo: [new Address($this->data['email'], $this->data['name'])],
            subject: 'Reporte de fallo en Kaica: ' . $this->data['service_name'],
        );
    }

    public function content(): Content
    {
        return new Content(view: 'emails.bug-report');
    }
}
