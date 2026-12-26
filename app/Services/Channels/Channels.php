<?php

namespace App\Services\Channels;

use App\Contracts\MessagingChannel;
use App\Models\ChannelConnection;
use App\Services\PlanLimits;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class Channels
{
    public const NAMES = ['whatsapp' => 'WhatsApp', 'instagram' => 'Instagram', 'messenger' => 'Facebook Messenger', 'x' => 'X'];

    public static function driver(string $channel): MessagingChannel
    {
        return $channel === 'web' ? app(Web::class) : app(Zernio::class)->for($channel);
    }

    public static function name(string $channel): string
    {
        return self::NAMES[$channel] ?? ($channel === 'web' ? 'Website chat' : $channel);
    }

    /** Whether the Zernio keys needed to connect are in .env. */
    public static function configured(string $channel): bool
    {
        return isset(self::NAMES[$channel]) && ZernioClient::configured();
    }

    /** Why nothing may be sent or auto-answered on this connection, or null. Incoming messages are still stored. */
    public static function block(ChannelConnection $c): ?string
    {
        if ($c->status === 'reconnect') {
            return 'Connect this account again on the Channels page to reply.';
        }
        if ($why = app(PlanLimits::class)->platformBlock($c->business_id, $c->channel)) {
            return $why;
        }

        return self::withinLimit($c) ? null : 'Your plan does not cover this channel. Change plan or disconnect another channel.';
    }

    /** After a downgrade only the earliest connections, up to the plan's number, may still send. */
    public static function withinLimit(ChannelConnection $c): bool
    {
        // The website chat has its own feature and does not count as a connected channel.
        if ($c->channel === 'web') {
            return true;
        }
        $limit = app(PlanLimits::class)->limit('channels', $c->business_id);
        if ($limit === null) {
            return true;
        }

        return ChannelConnection::withoutGlobalScope('business')->where('business_id', $c->business_id)->where('status', '!=', 'disconnected')->where('channel', '!=', 'web')
            ->orderBy('connected_at')->orderBy('id')->get()
            ->filter(fn ($x) => app(PlanLimits::class)->platformBlock($x->business_id, $x->channel) === null)
            ->take($limit)->pluck('id')->contains($c->id);
    }

    /** Creates or revives a connection, holding the plan's channel limit under a lock. */
    public static function store(string $businessId, string $channel, string $externalId, array $values): ChannelConnection
    {
        return DB::transaction(function () use ($businessId, $channel, $externalId, $values) {
            DB::table('businesses')->where('id', $businessId)->lockForUpdate()->first();
            if ($why = app(PlanLimits::class)->platformBlock($businessId, $channel)) {
                throw new ChannelException($why);
            }
            $existing = ChannelConnection::withoutGlobalScope('business')->where(['channel' => $channel, 'external_id' => $externalId])->first();
            if ($existing && $existing->business_id !== $businessId && $existing->status !== 'disconnected') {
                throw new ChannelException('That account is already connected to another Shopbridge business.');
            }
            // One account per channel per business.
            if (ChannelConnection::where('business_id', $businessId)->where('channel', $channel)->where('status', '!=', 'disconnected')->where('external_id', '!=', $externalId)->exists()) {
                throw new ChannelException('Disconnect the current '.self::NAMES[$channel].' account first.');
            }
            $used = ChannelConnection::where('business_id', $businessId)->where('status', '!=', 'disconnected')->where('channel', '!=', 'web')
                ->when($existing, fn ($q) => $q->where('id', '!=', $existing->id))->count();
            app(PlanLimits::class)->ensureRoom('channels', $used, 'channel');
            // A number or page that moves to another business must not take the old chats with it.
            if ($existing && $existing->business_id !== $businessId) {
                $existing->update(['external_id' => substr($externalId.':old:'.$existing->id, 0, 80)]);
                $existing = null;
            }
            $first = ! ChannelConnection::where('business_id', $businessId)->where('channel', '!=', 'web')->where('status', '!=', 'disconnected')->exists();
            // A newly added channel answers customers automatically from the start.
            if (! $existing || $existing->status === 'disconnected') {
                $values['auto_reply'] = true;
            }
            $c = $existing ?? new ChannelConnection(['channel' => $channel, 'external_id' => $externalId]);
            $c->fill($values + ['status' => 'active', 'last_error' => null, 'connected_at' => $existing?->status === 'active' ? $existing->connected_at : now()]);
            $c->business_id = $businessId;
            $c->save();
            \App\Services\Ai\Permissions::switchOn($businessId, $first);

            return $c;
        });
    }
}
