<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class DownloadMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public string $businessName, public string $reference, public array $links, public int $days, public int $times)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Your downloads for order '.$this->reference);
    }

    public function content(): Content
    {
        return new Content(view: 'mail.downloads');
    }
}
