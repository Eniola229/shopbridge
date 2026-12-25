<?php

namespace App\Jobs;

use App\Models\Message;
use App\Services\Channels\ChannelException;
use App\Services\Channels\Channels;
use App\Services\Channels\ChatMedia;
use App\Services\Channels\Outbox;
use App\Services\Channels\Realtime;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class SendChatMessage implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    // Never retried by itself: a timeout may already have reached the customer. The seller presses Retry.
    // Only a rate limit releases the job (nothing was sent); the claim below stops any other repeat.
    public int $tries = 4;

    public function __construct(public string $messageId)
    {
    }

    public function handle(ChatMedia $media, Outbox $outbox, Realtime $realtime): void
    {
        // Claim it, so two workers cannot send the same message.
        if (! Message::withoutGlobalScope('business')->whereKey($this->messageId)->where('status', 'queued')->whereNull('sent_at')->update(['sent_at' => now()])) {
            return;
        }
        $m = Message::withoutGlobalScope('business')->findOrFail($this->messageId);
        $to = $m->conversation()->withoutGlobalScope('business')->firstOrFail();
        $c = $to->channelConnection()->withoutGlobalScope('business')->firstOrFail();
        try {
            // The plan may have changed while the message waited in the queue.
            if ($why = Channels::block($c)) {
                throw new ChannelException($why);
            }
            $human = $m->template ? false : $outbox->window($to, $m->sender === 'user');
            $externalId = Channels::driver($c->channel)->send($c, $to, [
                'key' => $m->id, 'type' => $m->type, 'text' => $m->body, 'name' => $m->media_name, 'mime' => $m->media_mime,
                'url' => $m->media_key ? $media->url($m, 60) : null, 'body' => fn () => $media->bytes($m), 'template' => $m->template,
            ], $human);
        } catch (\App\Services\Channels\RateLimited $e) {
            if ($this->attempts() < $this->tries) {
                $m->update(['sent_at' => null]);
                $this->release($e->retryAfter);
            } else {
                $m->update(['status' => 'failed', 'error' => $e->getMessage()]);
                $realtime->changed($m->business_id, $m->conversation_id);
            }

            return;
        } catch (\Throwable $e) {
            report($e);
            $m->update(['status' => 'failed', 'error' => $e instanceof ChannelException ? $e->getMessage() : 'The platform could not be reached.']);
            $realtime->changed($m->business_id, $m->conversation_id);

            return;
        }
        DB::transaction(function () use ($m, $externalId) {
            // The platform's echo of this message may have arrived first.
            Message::withoutGlobalScope('business')->where('conversation_id', $m->conversation_id)->where('external_id', $externalId)->where('id', '!=', $m->id)->delete();
            $m->update(['external_id' => $externalId, 'status' => 'sent', 'error' => null]);
        });
        $first = ! $c->last_outbound_at;
        $c->update(['last_outbound_at' => now()]);
        if ($first) {
            Cache::forget('channels:live');
        }
        $realtime->changed($m->business_id, $m->conversation_id);
    }

    public function failed(\Throwable $e): void
    {
        Message::withoutGlobalScope('business')->whereKey($this->messageId)->where('status', 'queued')->update(['status' => 'failed', 'error' => 'Sending stopped unexpectedly.', 'updated_at' => now()]);
    }
}
