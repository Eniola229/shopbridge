<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class PlanChangedMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    /** @param array<string, string> $limits label => amount */
    public function __construct(public string $name, public string $plan, public string $date, public array $limits)
    {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Your plan is now '.$this->plan);
    }

    public function content(): Content
    {
        return new Content(view: 'mail.plan-changed');
    }
}
