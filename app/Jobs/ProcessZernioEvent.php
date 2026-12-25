<?php

namespace App\Jobs;

use App\Services\Channels\Ingest;
use App\Services\Channels\ZernioEvents;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;

class ProcessZernioEvent implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 5;

    public function __construct(public string $eventId)
    {
    }

    public function backoff(): array
    {
        return [5, 30, 120, 600];
    }

    public function handle(Ingest $ingest): void
    {
        $row = DB::table('webhook_events')->where('provider', 'zernio')->where('event_id', $this->eventId)->first();
        if (! $row || $row->processed_at) {
            return;
        }
        try {
            foreach (ZernioEvents::parse((array) json_decode($row->payload, true)) as $event) {
                $ingest->handle($event);
            }
        } catch (\Throwable $e) {
            DB::table('webhook_events')->where('id', $row->id)->update(['error' => mb_substr($e->getMessage(), 0, 1000)]);
            throw $e;
        }
        DB::table('webhook_events')->where('id', $row->id)->update(['processed_at' => now(), 'error' => null]);
    }
}
