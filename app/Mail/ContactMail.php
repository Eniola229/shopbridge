<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class ContactMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public string $fromName, public string $fromEmail, public string $topic, public string $body)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Contact form: '.$this->topic, replyTo: [new Address($this->fromEmail, $this->fromName)]);
    }

    public function content(): Content
    {
        return new Content(view: 'mail.contact');
    }
}
