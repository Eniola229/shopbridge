<?php

namespace App\Console\Commands;

use App\Services\Channels\ZernioClient;
use Illuminate\Console\Command;

class ZernioWebhook extends Command
{
    protected $signature = 'shopbridge:zernio-webhook {url? : Defaults to APP_URL/webhooks/zernio}';

    protected $description = 'Register the Zernio webhook once and show its signing secret';

    public function handle(ZernioClient $zernio): int
    {
        $url = $this->argument('url') ?: rtrim((string) config('app.url'), '/').'/webhooks/zernio';
        foreach ($zernio->call('get', '/webhooks')['data'] ?? [] as $hook) {
            if (($hook['url'] ?? null) === $url) {
                $this->warn('A webhook for '.$url.' already exists. Delete it in Zernio first, or copy its secret from there.');

                return self::FAILURE;
            }
        }
        $made = $zernio->call('post', '/webhooks', ['name' => 'Shopbridge', 'url' => $url, 'events' => [
            'message.received', 'message.sent', 'message.delivered', 'message.read', 'message.failed', 'account.connected', 'account.disconnected',
        ]]);
        $this->info('Webhook created. Add this to the environment, then run php artisan optimize:clear:');
        $this->line('ZERNIO_WEBHOOK_SECRET='.$made['secret']);

        return self::SUCCESS;
    }
}
