<?php

namespace App\Jobs;

use App\Models\Message;
use App\Services\Ai\AiBlocked;
use App\Services\Ai\SalesAgent;
use App\Services\Channels\Outbox;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Cache;

class SalesAgentReply implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    // Not retried: a second run could message the customer or create an order twice.
    public int $tries = 5;

    public int $maxExceptions = 1;

    public int $timeout = 180;

    public function __construct(public string $messageId)
    {
    }

    public function handle(SalesAgent $agent, Outbox $outbox): void
    {
        $m = Message::withoutGlobalScope('business')->find($this->messageId);
        if (! $m) {
            return;
        }
        // One answer at a time for each conversation. Waiting turns are the only repeats.
        $lock = Cache::lock('sales-agent:'.$m->conversation_id, 200);
        if (! $lock->get()) {
            $this->release(15);

            return;
        }
        // The queue may hand out a long job a second time; a message is only ever answered once.
        if (! Cache::add('sales-answered:'.$m->id, 1, now()->addDay())) {
            $lock->release();

            return;
        }
        app()->instance('tenancy.business', $m->business_id);
        try {
            $agent->reply($m);
        } catch (\Throwable $e) {
            report($e);
            $to = $m->conversation()->first();
            if ($to) {
                $why = $e instanceof AiBlocked ? $e->getMessage() : 'Please reply yourself.';
                $outbox->note($to, 'The assistant could not answer this one. '.$why);
                \App\Services\Channels\Team::tell($to, 'A customer is waiting', 'The assistant could not answer. Please reply yourself.', null);
            }
        } finally {
            app()->forgetInstance('tenancy.business');
            $lock->release();
        }
    }
}
