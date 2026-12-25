<?php

namespace App\Jobs;

use App\Services\Billing\Subscriptions;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class ProcessBachsEvent implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 6;

    public function __construct(public string $eventId)
    {
    }

    public function backoff(): array
    {
        return [10, 60, 300, 900, 3600];
    }

    public function handle(Subscriptions $subscriptions): void
    {
        $row = DB::table('webhook_events')->where('provider', 'bachs')->where('event_id', $this->eventId)->first();
        if (! $row || $row->processed_at) {
            return;
        }
        $event = json_decode($row->payload, true);
        try {
            $subscriptions->handle($event['type'], $event['data'] ?? [], Carbon::parse($event['created_at'] ?? $row->created_at));
        } catch (\Throwable $e) {
            DB::table('webhook_events')->where('id', $row->id)->update(['error' => mb_substr($e->getMessage(), 0, 1000)]);
            throw $e;
        }
        DB::table('webhook_events')->where('id', $row->id)->update(['processed_at' => now(), 'error' => null]);
    }
}
