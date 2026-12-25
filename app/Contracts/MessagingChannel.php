<?php

namespace App\Contracts;

use App\Models\ChannelConnection;
use App\Models\Conversation;

/** One driver per messaging platform. */
interface MessagingChannel
{
    /**
     * @param  array{type: string, text?: ?string, url?: ?string, name?: ?string, mime?: ?string, body?: ?\Closure}  $message
     * @return string the platform's message ID
     */
    public function send(ChannelConnection $c, Conversation $to, array $message, bool $humanAgent = false): string;

    /** @return array<string, int> MIME types this platform takes, with the largest size in bytes */
    public function attachments(): array;

    /** Longest text in bytes. */
    public function textLimit(): int;

    /** Hours after the customer's last message in which a free reply is allowed; null when there is no window. */
    public function windowHours(): ?int;

    /** @param array{id?: string, url?: string} $ref @return string the file's bytes */
    public function download(ChannelConnection $c, array $ref): string;

    /** The customer's display name, when the platform will tell us. */
    public function contactName(ChannelConnection $c, string $contactId): ?string;

    public function disconnect(ChannelConnection $c): void;
}
