<?php

namespace App\Services\Channels;

use App\Jobs\AutoAvailabilityReply;
use App\Jobs\DownloadChatMedia;
use App\Models\ChannelConnection;
use App\Models\Conversation;
use App\Models\Customer;
use App\Models\Message;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Saves what the platforms report. Safe to run twice with the same event. */
class Ingest
{
    public function __construct(private Realtime $realtime)
    {
    }

    public function handle(array $event): void
    {
        $c = ChannelConnection::withoutGlobalScope('business')->where(['channel' => $event['channel'], 'external_id' => $event['account']])
            ->where('status', '!=', 'disconnected')->first();
        if (! $c) {
            return;
        }
        match ($event['type']) {
            'message' => $this->message($c, $event),
            'status' => $this->status($c, $event['id'], $event['status'], $event['error'] ?? null),
            'read' => $this->readUntil($c, $event['contact'], $event['until']),
            default => null,
        };
    }

    private function conversation(ChannelConnection $c, array $e): Conversation
    {
        $query = fn () => Conversation::withoutGlobalScope('business')->where('channel_connection_id', $c->id);
        $found = $query()->where(fn ($q) => $q->where('contact_id', $e['contact'])
            ->when($e['alt'], fn ($q, $alt) => $q->orWhere('contact_alt_id', $alt)))->first();
        if (! $found) {
            DB::table('conversations')->insertOrIgnore([
                'id' => (string) Str::uuid7(), 'business_id' => $c->business_id, 'channel_connection_id' => $c->id, 'channel' => $c->channel,
                'contact_id' => $e['contact'], 'created_at' => now(), 'updated_at' => now(),
            ]);
            $found = $query()->where('contact_id', $e['contact'])->firstOrFail();
        }
        $fill = [];
        if ($e['alt'] && ! $found->contact_alt_id) {
            $fill['contact_alt_id'] = $e['alt'];
        }
        if ($e['phone'] && ! $found->contact_phone) {
            $fill['contact_phone'] = $e['phone'];
            // Link to a known customer only when exactly one has this number.
            $digits = preg_replace('/\D/', '', $e['phone']);
            $matches = Customer::withoutGlobalScope('business')->where('business_id', $c->business_id)->whereNotNull('phone')
                ->where('phone', 'like', '%'.substr($digits, -4).'%')->limit(200)->get()
                ->filter(fn ($x) => preg_replace('/\D/', '', $x->phone) === $digits);
            if (! $found->customer_id && $matches->count() === 1) {
                $fill['customer_id'] = $matches->first()->id;
            }
        }
        if (! $found->contact_name && ($name = $e['name'] ?? rescue(fn () => Channels::driver($c->channel)->contactName($c, $e['contact']), null, false))) {
            $fill['contact_name'] = Str::limit($name, 180, '');
        }
        if ($fill) {
            $found->update($fill);
        }

        return $found;
    }

    public function message(ChannelConnection $c, array $e): void
    {
        $conversation = $this->conversation($c, $e);
        $at = Carbon::createFromTimestamp($e['at'])->setTimezone(config('app.timezone'));
        $id = (string) Str::uuid7();
        $created = DB::table('messages')->insertOrIgnore([
            'id' => $id, 'business_id' => $c->business_id, 'conversation_id' => $conversation->id, 'external_id' => $e['id'],
            'direction' => $e['echo'] ? 'out' : 'in', 'sender' => $e['echo'] ? 'user' : 'customer', 'type' => $e['kind'],
            'body' => $e['text'] === null ? null : mb_substr($e['text'], 0, 10000), 'status' => $e['echo'] ? 'sent' : 'received',
            'sent_at' => $at, 'created_at' => now(), 'updated_at' => now(),
        ]);
        if (! $created) {
            return; // delivered twice
        }
        $preview = Str::limit($e['text'] ?? ucfirst($e['kind']), 120);
        $conversation->update(['preview' => $preview, 'last_message_at' => now()]
            + ($e['echo'] ? [] : ['last_inbound_at' => $conversation->last_inbound_at?->gt($at) ? $conversation->last_inbound_at : $at->min(now())]));
        if (! $e['echo']) {
            Conversation::withoutGlobalScope('business')->whereKey($conversation->id)->increment('unread_count');
            $first = ! $c->last_inbound_at;
            $c->update(['last_inbound_at' => now()]);
            if ($first) {
                Cache::forget('channels:live');
            }
        }
        if ($e['media']) {
            DownloadChatMedia::dispatch($id, $e['media']);
        } elseif (! $e['echo'] && preg_match('~https?://~i', (string) $e['text'])) {
            AutoAvailabilityReply::dispatch($id);
        }
        $this->realtime->changed($c->business_id, $conversation->id);
    }

    private function status(ChannelConnection $c, string $externalId, string $status, ?string $error): void
    {
        $m = Message::withoutGlobalScope('business')->where('business_id', $c->business_id)->where('external_id', $externalId)->where('direction', 'out')->first();
        if (! $m || (Message::RANK[$status] ?? 0) <= (Message::RANK[$m->status] ?? 0) && ! ($status === 'failed' && $m->status === 'sent')) {
            return;
        }
        $m->update(['status' => $status, 'error' => $status === 'failed' ? mb_substr($error ?? 'The platform could not deliver it.', 0, 480) : null]);
        $this->realtime->changed($c->business_id, $m->conversation_id);
    }

    private function readUntil(ChannelConnection $c, string $contact, int $until): void
    {
        $conversation = Conversation::withoutGlobalScope('business')->where('channel_connection_id', $c->id)->where('contact_id', $contact)->first();
        if (! $conversation) {
            return;
        }
        Message::withoutGlobalScope('business')->where('conversation_id', $conversation->id)->where('direction', 'out')
            ->whereIn('status', ['sent', 'delivered'])->where('sent_at', '<=', Carbon::createFromTimestamp($until)->setTimezone(config('app.timezone')))
            ->update(['status' => 'read', 'updated_at' => now()]);
        $this->realtime->changed($c->business_id, $conversation->id);
    }
}
