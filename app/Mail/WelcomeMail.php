<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class WelcomeMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $name,
    ) {
    }

    public static function sendTo(\App\Models\User $user): void
    {
        \Illuminate\Support\Facades\Mail::to($user->email)->queue(new self($user->name));
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Welcome to '.config('shopbridge.name'));
    }

    public function content(): Content
    {
        return new Content(view: 'mail.welcome');
    }
}
