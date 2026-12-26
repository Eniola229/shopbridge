<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** A message from a merchant's shop to their customer. */
class ShopMail extends Mailable implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $heading, public string $text, public ?string $link = null, public ?string $linkLabel = null)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->heading);
    }

    public function content(): Content
    {
        return new Content(view: 'mail.shop');
    }
}
