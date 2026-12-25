<?php

namespace App\Console\Commands;

use App\Models\ChannelConnection;
use App\Services\Channels\Ingest;
use App\Services\Channels\X;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

class PollX extends Command
{
    protected $signature = 'shopbridge:poll-x';

    protected $description = 'Collect new X direct messages';

    public function handle(X $x, Ingest $ingest): int
    {
        if (! Cache::add('x:polled', 1, config('channels.x.poll_minutes') * 60 - 5)) {
            return self::SUCCESS;
        }
        foreach (ChannelConnection::withoutGlobalScope('business')->where('channel', 'x')->where('status', '!=', 'disconnected')->get() as $c) {
            try {
                $this->collect($c, $x, $ingest);
                $c->update(['status' => 'active', 'last_error' => null]);
            } catch (\Throwable $e) {
                report($e);
                $c->update(['status' => 'error', 'last_error' => mb_substr($e->getMessage(), 0, 500)]);
            }
        }

        return self::SUCCESS;
    }

    private function collect(ChannelConnection $c, X $x, Ingest $ingest): void
    {
        $seen = (string) ($c->meta['last_event'] ?? '0');
        $newer = fn (string $id) => strlen($id) <=> strlen($seen) ?: strcmp($id, $seen);
        $events = [];
        $users = [];
        $media = [];
        $page = null;
        for ($n = 0; $n < 3; $n++) {
            $data = $x->events($c, 20, $page);
            foreach ($data['includes']['users'] ?? [] as $u) {
                $users[$u['id']] = $u['name'] ?? $u['username'] ?? null;
            }
            foreach ($data['includes']['media'] ?? [] as $f) {
                $media[$f['media_key']] = $f;
            }
            $fresh = array_values(array_filter($data['data'] ?? [], fn ($e) => $newer((string) $e['id']) > 0));
            $events = array_merge($events, $fresh);
            $page = $data['meta']['next_token'] ?? null;
            if (! $page || count($fresh) < count($data['data'] ?? [])) {
                break;
            }
        }
        foreach (array_reverse($events) as $e) {
            $sender = (string) ($e['sender_id'] ?? '');
            // One-to-one conversations are named "<id>-<id>"; groups are not handled.
            $ids = explode('-', (string) ($e['dm_conversation_id'] ?? ''));
            $at = Carbon::parse($e['created_at'] ?? 'now')->setTimezone(config('app.timezone'));
            if (count($ids) !== 2 || ! in_array($c->external_id, $ids, true) || $at->lt($c->connected_at->copy()->subMinute())) {
                continue;
            }
            $echo = $sender === $c->external_id;
            $contact = $ids[0] === $c->external_id ? $ids[1] : $ids[0];
            $file = $media[$e['attachments']['media_keys'][0] ?? ''] ?? null;
            $url = $file['url'] ?? null;
            $ingest->message($c, [
                'echo' => $echo, 'id' => (string) $e['id'], 'contact' => $contact, 'alt' => null, 'phone' => null, 'name' => $echo ? null : ($users[$sender] ?? null),
                'kind' => $url ? ($file['type'] === 'photo' ? 'image' : 'video') : 'text',
                'text' => $e['text'] ?? ($file ? 'Attachment: open it in X' : null), 'media' => $url ? ['url' => $url, 'name' => null] : null, 'at' => $at->timestamp,
            ]);
        }
        if ($events) {
            $c->update(['meta' => ['last_event' => (string) $events[0]['id']] + ($c->meta ?? [])]);
        }
    }
}
