<?php

namespace App\Jobs;

use App\Services\Tracking\Senders;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;

class SendTrackingEvent implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 5;

    public function __construct(public string $deliveryId)
    {
    }

    public function backoff(): array
    {
        return [30, 300, 1800, 7200];
    }

    public function handle(Senders $senders): void
    {
        $d = DB::table('tracking_deliveries')->where('id', $this->deliveryId)->first();
        if (! $d || $d->status === 'sent') {
            return;
        }
        $payload = DB::table('tracking_events')->where('id', $d->tracking_event_id)->value('payload');
        $row = DB::table('tracking_deliveries')->where('id', $d->id);
        try {
            $senders->send($d->service, json_decode($payload, true));
        } catch (\Throwable $e) {
            $row->update(['status' => 'failed', 'attempts' => $d->attempts + 1, 'error' => mb_substr($e->getMessage(), 0, 300), 'updated_at' => now()]);
            throw $e;
        }
        $row->update(['status' => 'sent', 'attempts' => $d->attempts + 1, 'error' => null, 'updated_at' => now()]);
    }
}
