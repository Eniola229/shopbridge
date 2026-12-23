<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class TeamInvitationMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $businessName,
        public string $roleName,
        public string $link,
        public string $expires,
    ) {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'You are invited to join '.$this->businessName);
    }

    public function content(): Content
    {
        return new Content(view: 'mail.team-invitation');
    }
}
