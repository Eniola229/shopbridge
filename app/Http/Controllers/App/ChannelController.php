<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\ChannelConnection;
use App\Services\AuditLogger;
use App\Services\Channels\ChannelException;
use App\Services\Channels\Channels;
use App\Services\Channels\ChatMedia;
use App\Services\Channels\ZernioClient;
use App\Services\PlanLimits;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** The owner connects and disconnects messaging accounts here, through Zernio. */
class ChannelController extends Controller
{
    private function owner(Request $request): string
    {
        abort_unless($request->user()->isBusinessOwner(), 403, 'Only the owner can manage channels.');

        return $request->user()->business()->id;
    }

    public function index(Request $request)
    {
        $businessId = $this->owner($request);

        return view('app.channels.index', [
            'connections' => ChannelConnection::where('status', '!=', 'disconnected')->get()->keyBy('channel'),
            'limit' => app(PlanLimits::class)->limit('channels', $businessId),
            'storageReady' => ChatMedia::ready(),
        ]);
    }

    /** Asks Zernio for a sign-in link, after the plan allows the platform. */
    public function start(Request $request, string $channel, ZernioClient $zernio)
    {
        $businessId = $this->owner($request);
        abort_unless(Channels::configured($channel), 404);
        if ($why = app(PlanLimits::class)->connectBlock($businessId, $channel)) {
            return $this->back()->with('error', $why);
        }
        try {
            $made = $zernio->connect($zernio->profile($businessId), $channel, route('app.channels.callback', $channel));
        } catch (ChannelException $e) {
            return $this->back()->with('error', $e->getMessage());
        }
        $url = (string) ($made['authUrl'] ?? '');
        $request->session()->put('zernio_connect.'.$channel, ['id' => (string) ($made['id'] ?? ''), 'business' => $businessId]);
        // Zernio may switch an earlier account back on without a sign-in.
        if (($made['status'] ?? '') === 'connected') {
            return redirect()->route('app.channels.callback', $channel);
        }
        abort_unless(str_starts_with($url, 'https://'), 502);

        // A page that moves on, because the security policy blocks a form that redirects off-site.
        return response()->view('app.channels.redirect', ['url' => $url]);
    }

    /** Nothing in the query string is trusted: the result is read back from Zernio. */
    public function callback(Request $request, string $channel, ZernioClient $zernio)
    {
        $businessId = $this->owner($request);
        $held = $request->session()->pull('zernio_connect.'.$channel);
        abort_unless($held && $held['business'] === $businessId && $held['id'] !== '', 403, 'This sign-in has expired. Start again.');
        try {
            $made = $zernio->connection($held['id']);
            if (($made['status'] ?? '') !== 'connected') {
                return $this->back()->with('error', 'The account was not connected. '.($made['error']['message'] ?? 'Try again.'));
            }
            $profile = $zernio->profile($businessId);
            $account = collect($zernio->accounts($profile))->first(fn ($a) => in_array($a['id'] ?? null, $made['accountIds'] ?? [], true)
                && ($a['platform'] ?? '') === ZernioClient::PLATFORMS[$channel]);
            if (! $account) {
                throw new ChannelException('The connected account could not be found.');
            }
            try {
                $c = $this->save($businessId, $channel, (string) $account['id'], $account);
            } catch (ChannelException $e) {
                // Zernio charges per account, so a refused one is removed straight away.
                rescue(fn () => $zernio->disconnect((string) $account['id']));
                throw $e;
            }
        } catch (ChannelException $e) {
            return $this->back()->with('error', $e->getMessage());
        }
        AuditLogger::log('channel.connected', null, [], ['channel' => $c->channel]);

        return $this->back()->with('status', Channels::NAMES[$channel].' connected. Send it a test message to check it.');
    }

    private function save(string $businessId, string $channel, string $accountId, array $account): ChannelConnection
    {
        $handle = (string) ($account['username'] ?? $account['displayName'] ?? '');

        return DB::transaction(function () use ($businessId, $channel, $accountId, $handle) {
            // Move the old direct connection to the Zernio account, so its chats stay with it.
            $old = ChannelConnection::where(['business_id' => $businessId, 'channel' => $channel, 'status' => 'reconnect'])->first();
            if ($old && ! ChannelConnection::withoutGlobalScope('business')->where(['channel' => $channel, 'external_id' => $accountId])->exists()) {
                $old->update(['external_id' => $accountId, 'access_token' => null, 'refresh_token' => null, 'token_expires_at' => null, 'meta' => null]);
            }

            return Channels::store($businessId, $channel, $accountId, ['name' => Str::limit($handle !== '' ? $handle : Channels::NAMES[$channel], 180, '')]);
        });
    }

    public function settings(Request $request, ChannelConnection $connection)
    {
        $this->owner($request);
        $connection->update(['auto_reply' => $request->boolean('auto_reply')]);

        return $this->back()->with('status', 'Saved.');
    }

    public function destroy(Request $request, ChannelConnection $connection, ZernioClient $zernio)
    {
        $this->owner($request);
        // Old direct connections have nothing to remove at Zernio.
        if ($connection->status !== 'reconnect') {
            try {
                $zernio->disconnect($connection->external_id);
            } catch (ChannelException $e) {
                return $this->back()->with('error', 'Not disconnected: '.$e->getMessage());
            }
        }
        $connection->update(['status' => 'disconnected', 'access_token' => null, 'refresh_token' => null, 'auto_reply' => false, 'last_inbound_at' => null, 'last_outbound_at' => null, 'meta' => null, 'last_error' => null]);
        Cache::forget('channels:live');
        AuditLogger::log('channel.disconnected', null, [], ['channel' => $connection->channel]);

        return $this->back()->with('status', Channels::NAMES[$connection->channel].' disconnected. Past conversations are kept.');
    }

    private function back()
    {
        return redirect()->route('app.channels.index');
    }
}
