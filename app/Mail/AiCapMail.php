<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class AiCapMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public string $line, public string $link)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'AI spending is close to its cap');
    }

    public function content(): Content
    {
        return new Content(view: 'mail.ai-cap');
    }
}
