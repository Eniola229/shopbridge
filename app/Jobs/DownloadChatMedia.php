<?php

namespace App\Jobs;

use App\Models\Message;
use App\Services\Channels\ChannelException;
use App\Services\Channels\Channels;
use App\Services\Channels\ChatMedia;
use App\Services\Channels\Realtime;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class DownloadChatMedia implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public function __construct(public string $messageId, public array $ref, public bool $quiet = false)
    {
    }

    public function backoff(): array
    {
        return [15, 120];
    }

    public function handle(ChatMedia $media, Realtime $realtime): void
    {
        $m = Message::withoutGlobalScope('business')->find($this->messageId);
        if (! $m || $m->media_key) {
            return;
        }
        $connection = $m->conversation()->withoutGlobalScope('business')->first()?->channelConnection()->withoutGlobalScope('business')->first();
        if (! $connection) {
            return;
        }
        try {
            if (! ChatMedia::ready()) {
                throw new ChannelException('File storage is not set up.');
            }
            $media->store($m, Channels::driver($connection->channel)->download($connection, $this->ref), $this->ref['name'] ?? null);
        } catch (ChannelException|ValidationException|HttpException $e) {
            // Retrying will not help; say so in the thread.
            $m->update(['error' => mb_substr('Attachment not saved. '.$e->getMessage(), 0, 480)]);
        }
        $realtime->changed($m->business_id, $m->conversation_id);
        if ($this->quiet) {
            return;
        }
        if ($m->direction === 'in' && \App\Services\Ai\SalesAgent::active($m->business_id)) {
            SalesAgentReply::dispatch($m->id);
        } elseif ($m->media_key && $m->type === 'image' && $m->direction === 'in') {
            AutoAvailabilityReply::dispatch($m->id);
        }
    }

    public function failed(\Throwable $e): void
    {
        Message::withoutGlobalScope('business')->whereKey($this->messageId)->update(['error' => 'Attachment could not be downloaded.', 'updated_at' => now()]);
    }
}
