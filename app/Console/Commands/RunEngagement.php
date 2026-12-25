<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Notify\Notifier;
use Illuminate\Console\Command;

class RunEngagement extends Command
{
    protected $signature = 'shopbridge:engage';

    protected $description = 'Remind owners about unfinished steps, within their limits and quiet hours';

    public function handle(Notifier $notifier): int
    {
        foreach (User::where('status', 'active')->whereNotNull('email_verified_at')->lazyById(200) as $u) {
            rescue(fn () => $notifier->remind($u));
        }

        return self::SUCCESS;
    }
}
