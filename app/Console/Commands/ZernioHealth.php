<?php

namespace App\Console\Commands;

use App\Models\ChannelConnection;
use App\Services\Channels\ZernioClient;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ZernioHealth extends Command
{
    protected $signature = 'shopbridge:zernio-health';

    protected $description = 'Check connected accounts and flag those that need reconnecting';

    public function handle(ZernioClient $zernio): int
    {
        if (! ZernioClient::configured()) {
            return self::SUCCESS;
        }
        $rows = ChannelConnection::withoutGlobalScope('business')->whereIn('status', ['active', 'error'])->where('channel', '!=', 'web')->get()->groupBy('business_id');
        foreach ($rows as $businessId => $connections) {
            $profile = DB::table('businesses')->where('id', $businessId)->value('zernio_profile_id');
            if (! $profile) {
                continue;
            }
            try {
                $health = collect($zernio->health($profile))->keyBy('id');
            } catch (\Throwable $e) {
                report($e);

                continue;
            }
            foreach ($connections as $c) {
                if (! $h = $health->get($c->external_id)) {
                    continue;
                }
                $bad = (bool) ($h['needsReconnect'] ?? false);
                $c->update(['status' => $bad ? 'error' : 'active', 'last_error' => $bad ? mb_substr('Connect this account again. '.implode(' ', (array) ($h['issues'] ?? [])), 0, 500) : null]);
            }
        }

        return self::SUCCESS;
    }
}
