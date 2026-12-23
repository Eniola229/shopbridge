<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class AdminInvitationMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $name,
        public string $roleName,
        public string $link,
        public string $expires,
    ) {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'You have been invited to the '.config('shopbridge.name').' admin team');
    }

    public function content(): Content
    {
        return new Content(view: 'mail.admin-invitation');
    }
}
