<?php

namespace App\Console\Commands;

use App\Jobs\ProcessZernioEvent;
use App\Models\ChannelConnection;
use App\Services\Channels\RateLimited;
use App\Services\Channels\Recovery;
use App\Services\Channels\ZernioClient;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ZernioRecover extends Command
{
    protected $signature = 'shopbridge:zernio-recover {--hours= : Look back this many hours, for a manual recovery}';

    protected $description = 'Switch the webhook back on if Zernio stopped it, and fetch messages that never arrived';

    public function handle(ZernioClient $zernio, Recovery $recovery): int
    {
        if (! ZernioClient::configured()) {
            return self::SUCCESS;
        }
        $this->webhook($zernio);

        // Events that arrived but were never processed (worker down, or every retry failed).
        foreach (DB::table('webhook_events')->where('provider', 'zernio')->whereNull('processed_at')
            ->whereBetween('created_at', [now()->subDays(3), now()->subMinutes(15)])->orderBy('created_at')->limit(500)->pluck('event_id') as $id) {
            ProcessZernioEvent::dispatch($id);
        }

        $hours = $this->option('hours') ? max(1, (int) $this->option('hours')) : null;
        foreach (ChannelConnection::withoutGlobalScope('business')->whereIn('status', ['active', 'error'])->where('channel', '!=', 'web')->orderBy('synced_at')->get() as $c) {
            try {
                $recovery->sweep($c, $hours);
            } catch (RateLimited $e) {
                $this->warn('Rate limited. The next run carries on from here.');
                break;
            } catch (\Throwable $e) {
                report($e);
                $this->warn($c->channel.' '.$c->id.': '.$e->getMessage());
            }
        }

        return self::SUCCESS;
    }

    private function webhook(ZernioClient $zernio): void
    {
        rescue(function () use ($zernio) {
            $url = rtrim((string) config('app.url'), '/').'/webhooks/zernio';
            foreach ($zernio->call('get', '/webhooks')['data'] ?? [] as $hook) {
                if (($hook['url'] ?? null) === $url && ($hook['isActive'] ?? true) === false) {
                    $zernio->call('patch', '/webhooks/'.rawurlencode($hook['id']), ['isActive' => true]);
                    logger()->warning('Zernio webhook had been switched off and is on again.', ['reason' => $hook['disabledReason'] ?? null]);
                }
            }
        });
    }
}
