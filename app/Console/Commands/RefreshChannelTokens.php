<?php

namespace App\Console\Commands;

use App\Models\ChannelConnection;
use App\Services\Channels\Instagram;
use Illuminate\Console\Command;

class RefreshChannelTokens extends Command
{
    protected $signature = 'shopbridge:channel-tokens';

    protected $description = 'Renew Instagram tokens before they expire';

    public function handle(Instagram $instagram): int
    {
        ChannelConnection::withoutGlobalScope('business')->where('channel', 'instagram')->where('status', '!=', 'disconnected')
            ->where('token_expires_at', '<', now()->addDays(10))->each(function (ChannelConnection $c) use ($instagram) {
                try {
                    $instagram->refresh($c);
                } catch (\Throwable $e) {
                    report($e);
                    $c->update(['status' => 'error', 'last_error' => 'The Instagram sign-in could not be renewed. Connect the account again.']);
                }
            });

        return self::SUCCESS;
    }
}
