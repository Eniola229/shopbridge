<?php

namespace App\Services\Channels;

use App\Contracts\MessagingChannel;
use App\Models\ChannelConnection;
use App\Models\Conversation;

/** The chat button on the merchant's own website. The visitor's browser reads replies from our database. */
class Web implements MessagingChannel
{
    public function send(ChannelConnection $c, Conversation $to, array $message, bool $humanAgent = false): string
    {
        return 'web-'.$message['key'];
    }

    public function attachments(): array
    {
        return [];
    }

    public function textLimit(): int
    {
        return 4000;
    }

    public function windowHours(): ?int
    {
        return null;
    }

    public function download(ChannelConnection $c, array $ref): string
    {
        throw new ChannelException('Website chat has no files.');
    }

    public function contactName(ChannelConnection $c, string $contactId): ?string
    {
        return null;
    }

    public function disconnect(ChannelConnection $c): void
    {
    }
}
