<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class OrderStatusMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public string $businessName, public string $reference, public string $status, public string $total)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Order '.$this->reference.': '.$this->status);
    }

    public function content(): Content
    {
        return new Content(view: 'mail.order-status');
    }
}
