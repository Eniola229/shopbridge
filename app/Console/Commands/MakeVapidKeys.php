<?php

namespace App\Console\Commands;

use App\Services\Notify\WebPush;
use Illuminate\Console\Command;

class MakeVapidKeys extends Command
{
    protected $signature = 'shopbridge:vapid';

    protected $description = 'Make the key pair for browser push notices';

    public function handle(): int
    {
        $k = WebPush::keys();
        $this->line('VAPID_PUBLIC_KEY='.$k['public']);
        $this->line('VAPID_PRIVATE_KEY='.$k['private']);

        return self::SUCCESS;
    }
}
