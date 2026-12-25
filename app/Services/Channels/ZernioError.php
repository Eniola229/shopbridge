<?php

namespace App\Services\Channels;

class ZernioError extends ChannelException
{
    public function __construct(string $message, public int $status = 0, public string $errorCode = '', public array $details = [])
    {
        parent::__construct($message);
    }
}
