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
        return app(['whatsapp' => WhatsApp::class, 'instagram' => Instagram::class, 'messenger' => Messenger::class, 'x' => X::class][$channel]);
    }

    /** Whether the platform keys needed to connect are in .env. */
    public static function configured(string $channel): bool
    {
        return match ($channel) {
            'whatsapp', 'messenger' => config('channels.meta.app_id') && config('channels.meta.app_secret') && config('channels.meta.verify_token'),
            'instagram' => config('channels.instagram.app_id') && config('channels.instagram.app_secret') && config('channels.meta.verify_token'),
            'x' => (bool) config('channels.x.client_id') && (bool) config('channels.x.client_secret'),
            default => false,
        };
    }

    /**
     * Channels proven to work here: a real message has come in and a reply has gone out.
     * Only these lose their "Coming soon" label.
     *
     * @return list<string>
     */
    public static function live(): array
    {
        return rescue(fn () => Cache::remember('channels:live', 300, fn () => DB::table('channel_connections')
            ->whereNotNull('last_inbound_at')->whereNotNull('last_outbound_at')->distinct()->pluck('channel')->all()), [], false);
    }

    /** After a downgrade only the earliest connections, up to the plan's number, may still send. */
    public static function withinLimit(ChannelConnection $c): bool
    {
        $limit = app(PlanLimits::class)->limit('channels', $c->business_id);
        if ($limit === null) {
            return true;
        }

        return ChannelConnection::withoutGlobalScope('business')->where('business_id', $c->business_id)->where('status', '!=', 'disconnected')
            ->orderBy('connected_at')->orderBy('id')->limit($limit)->pluck('id')->contains($c->id);
    }

    /** Creates or revives a connection, holding the plan's channel limit under a lock. */
    public static function store(string $businessId, string $channel, string $externalId, array $values): ChannelConnection
    {
        return DB::transaction(function () use ($businessId, $channel, $externalId, $values) {
            DB::table('businesses')->where('id', $businessId)->lockForUpdate()->first();
            $existing = ChannelConnection::withoutGlobalScope('business')->where(['channel' => $channel, 'external_id' => $externalId])->first();
            if ($existing && $existing->business_id !== $businessId && $existing->status !== 'disconnected') {
                throw new ChannelException('That account is already connected to another Shopbridge business.');
            }
            // One account per channel per business.
            if (ChannelConnection::where('business_id', $businessId)->where('channel', $channel)->where('status', '!=', 'disconnected')->where('external_id', '!=', $externalId)->exists()) {
                throw new ChannelException('Disconnect the current '.self::NAMES[$channel].' account first.');
            }
            $used = ChannelConnection::where('business_id', $businessId)->where('status', '!=', 'disconnected')
                ->when($existing, fn ($q) => $q->where('id', '!=', $existing->id))->count();
            app(PlanLimits::class)->ensureRoom('channels', $used, 'channel');
            // A number or page that moves to another business must not take the old chats with it.
            if ($existing && $existing->business_id !== $businessId) {
                $existing->update(['external_id' => substr($externalId.':old:'.$existing->id, 0, 80)]);
                $existing = null;
            }
            $c = $existing ?? new ChannelConnection(['channel' => $channel, 'external_id' => $externalId]);
            $c->fill($values + ['status' => 'active', 'last_error' => null, 'connected_at' => $existing?->status === 'active' ? $existing->connected_at : now()]);
            $c->business_id = $businessId;
            $c->save();

            return $c;
        });
    }
}
