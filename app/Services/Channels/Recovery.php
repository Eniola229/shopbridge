<?php

namespace App\Services\Channels;

use App\Models\ChannelConnection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Reads back from Zernio what the webhook did not deliver. Safe to run as often as wanted:
 * a message already saved is ignored. Recovered messages are never answered automatically.
 */
class Recovery
{
    public function __construct(private ZernioClient $zernio, private Ingest $ingest)
    {
    }

    /** @param ?int $hours look back this far instead of carrying on from the last sweep */
    public function sweep(ChannelConnection $c, ?int $hours = null): void
    {
        // Very new messages are left for the webhook, so the assistant still gets to answer them.
        $settled = now()->subMinutes(5);
        if ($hours) {
            $since = now()->subHours($hours);
        } elseif ($c->synced_at) {
            $since = Carbon::parse($c->synced_at);
        } else {
            $floor = now()->subDays(7);
            $since = $c->connected_at && Carbon::parse($c->connected_at)->gt($floor) ? Carbon::parse($c->connected_at) : $floor;
        }

        $query = ['accountId' => $c->external_id, 'updatedSince' => $since->copy()->utc()->toIso8601ZuluString(), 'limit' => 100];
        $complete = true;
        do {
            $page = $this->zernio->call('get', '/conversations', $query);
            if (($page['meta']['accountsFailed'] ?? 0) > 0) {
                return;
            }
            foreach ($page['data'] ?? [] as $conversation) {
                if (($conversation['accountId'] ?? null) !== $c->external_id || empty($conversation['id'])) {
                    continue;
                }
                try {
                    $this->conversation($c, $conversation, $since->copy()->subHour(), $settled);
                } catch (RateLimited $e) {
                    throw $e;
                } catch (ZernioError $e) {
                    report($e);
                    // A server fault is tried again next time. A refusal would fail for ever, so it is skipped.
                    $complete = $complete && $e->status < 500;
                }
                if ($complete && ! empty($conversation['updatedAt'])) {
                    $this->remember($c, Carbon::parse($conversation['updatedAt']), $settled);
                }
            }
            $query['cursor'] = $page['pagination']['nextCursor'] ?? null;
        } while ($query['cursor']);

        if ($complete && ! empty($page['sync']['nextUpdatedSince'])) {
            $this->remember($c, Carbon::parse($page['sync']['nextUpdatedSince']), $settled);
        }
    }

    private function remember(ChannelConnection $c, Carbon $at, Carbon $settled): void
    {
        $at = $at->min($settled)->setTimezone(config('app.timezone'));
        if (! $c->synced_at || Carbon::parse($c->synced_at)->lt($at)) {
            $c->synced_at = $at->format('Y-m-d H:i:s');
            DB::table('channel_connections')->where('id', $c->id)->update(['synced_at' => $c->synced_at]);
        }
    }

    private function conversation(ChannelConnection $c, array $conversation, Carbon $from, Carbon $settled): void
    {
        $query = ['accountId' => $c->external_id, 'sort' => 'sent-desc', 'limit' => 100];
        $messages = [];
        $pages = 0;
        do {
            $page = $this->zernio->call('get', '/conversations/'.rawurlencode($conversation['id']).'/messages', $query);
            $older = false;
            foreach ($page['data'] ?? [] as $m) {
                $at = Carbon::parse($m['sentAt'] ?? $m['createdAt'] ?? 'now');
                if ($at->lt($from)) {
                    $older = true;
                } elseif ($at->lte($settled) && empty($m['isDeleted']) && empty($m['contentNotRetained'])) {
                    $messages[] = $m;
                }
            }
            $query['cursor'] = $page['pagination']['nextCursor'] ?? null;
        } while ($query['cursor'] && ! $older && ++$pages < 50);

        // Oldest first, read by the same parser as the webhook.
        foreach (array_reverse($messages) as $m) {
            $type = ($m['direction'] ?? '') === 'outgoing' ? 'message.sent' : 'message.received';
            $object = ['conversationId' => $conversation['id'], 'accountId' => $c->external_id, 'platform' => $conversation['platform'] ?? ($m['platform'] ?? '')] + $m;
            foreach (ZernioEvents::parse(['type' => $type, 'data' => ['object' => $object]]) as $event) {
                if ($event['echo']) {
                    $event['contact'] = (string) ($conversation['participantId'] ?? '');
                }
                $event['name'] = $conversation['participantName'] ?? $event['name'];
                $this->ingest->handle($event + ['recovered' => true]);
            }
        }
    }
}
