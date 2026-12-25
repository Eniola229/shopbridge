<?php

namespace App\Services\Channels;

/** Zernio or the platform asked us to wait; nothing was sent. */
class RateLimited extends ChannelException
{
    public function __construct(string $message, public int $retryAfter)
    {
        parent::__construct($message);
    }
}
