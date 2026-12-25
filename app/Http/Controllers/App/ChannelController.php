<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\ChannelConnection;
use App\Services\AuditLogger;
use App\Services\Channels\ChannelException;
use App\Services\Channels\Channels;
use App\Services\Channels\ChatMedia;
use App\Services\Channels\Instagram;
use App\Services\Channels\Messenger;
use App\Services\Channels\WhatsApp;
use App\Services\Channels\X;
use App\Services\PlanLimits;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** The owner connects and disconnects messaging accounts here. Nothing is saved until the platform accepts it. */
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
            'pages' => array_map(fn ($p) => ['id' => $p['id'], 'name' => $p['name']], $this->heldPages($request)),
            'storageReady' => ChatMedia::ready(),
            'signup' => config('channels.meta.whatsapp_config_id') && Channels::configured('whatsapp'),
        ]);
    }

    /** Sends the owner to the platform to sign in. */
    public function start(Request $request, string $channel)
    {
        $this->owner($request);
        abort_unless(in_array($channel, ['instagram', 'messenger', 'x'], true) && Channels::configured($channel), 404);
        $state = Str::random(40);
        $verifier = Str::random(64);
        $request->session()->put('channel_oauth.'.$channel, ['state' => $state, 'verifier' => $verifier, 'business' => $request->user()->business()->id]);
        $redirect = route('app.channels.callback', $channel);

        return redirect()->away(match ($channel) {
            'instagram' => app(Instagram::class)->authorizeUrl($redirect, $state),
            'messenger' => app(Messenger::class)->authorizeUrl($redirect, $state),
            'x' => app(X::class)->authorizeUrl($redirect, $state, $verifier),
        });
    }

    public function callback(Request $request, string $channel)
    {
        $businessId = $this->owner($request);
        $held = $request->session()->pull('channel_oauth.'.$channel);
        abort_unless($held && $held['business'] === $businessId && hash_equals($held['state'], (string) $request->query('state')), 403, 'This sign-in has expired. Start again.');
        if (! is_string($code = $request->query('code'))) {
            return $this->back()->with('error', 'The connection was cancelled.');
        }
        $redirect = route('app.channels.callback', $channel);

        return $this->attempt(function () use ($request, $channel, $code, $redirect, $held, $businessId) {
            if ($channel === 'messenger') {
                $pages = app(Messenger::class)->pages($code, $redirect);
                if (! $pages) {
                    throw new ChannelException('No Facebook Page was shared. Choose your Page when Facebook asks.');
                }
                $request->session()->put('channel_pages', encrypt(['business' => $businessId, 'pages' => $pages]));

                return $this->back()->with('status', 'Choose the Page to connect.');
            }
            if ($channel === 'instagram') {
                $driver = app(Instagram::class);
                $a = $driver->connect($code, $redirect);
                $c = Channels::store($businessId, 'instagram', $a['id'], ['name' => $a['name'], 'access_token' => $a['token'], 'token_expires_at' => now()->addSeconds($a['expires'])]);
                $this->finish($c, fn () => $driver->subscribe($a['id'], $a['token']));
            } else {
                abort_unless($channel === 'x', 404);
                $a = app(X::class)->connect($code, $redirect, $held['verifier']);
                $c = Channels::store($businessId, 'x', $a['id'], ['name' => $a['name'], 'access_token' => $a['token'], 'refresh_token' => $a['refresh'], 'token_expires_at' => now()->addSeconds($a['expires'])]);
                $this->finish($c);
            }

            return $this->done($c);
        });
    }

    public function page(Request $request)
    {
        $businessId = $this->owner($request);
        $id = $request->validate(['page_id' => ['required', 'string', 'max:60']])['page_id'];
        $page = collect($this->heldPages($request))->firstWhere('id', $id);
        abort_unless($page, 404);

        return $this->attempt(function () use ($request, $businessId, $page) {
            $c = Channels::store($businessId, 'messenger', (string) $page['id'], ['name' => Str::limit($page['name'] ?? 'Facebook Page', 180, ''), 'access_token' => $page['access_token'], 'token_expires_at' => null]);
            $this->finish($c, fn () => app(Messenger::class)->subscribe((string) $page['id'], $page['access_token']));
            $request->session()->forget('channel_pages');

            return $this->done($c);
        });
    }

    /** Manual WhatsApp details (the test number in Meta's dashboard), or the result of Embedded Signup. */
    public function whatsapp(Request $request, WhatsApp $driver)
    {
        $businessId = $this->owner($request);
        abort_unless(Channels::configured('whatsapp'), 404);
        $data = $request->validate([
            'phone_number_id' => ['required', 'regex:/^\d{5,30}$/'], 'waba_id' => ['required', 'regex:/^\d{5,30}$/'],
            'token' => ['required_without:code', 'nullable', 'string', 'max:1000'], 'code' => ['nullable', 'string', 'max:2000'],
            'pin' => ['required_with:code', 'nullable', 'digits:6'],
        ]);

        return $this->attempt(function () use ($data, $driver, $businessId) {
            $token = empty($data['code']) ? $data['token'] : $driver->exchange($data['code']);
            $info = $driver->verify($data['phone_number_id'], $token);
            $c = Channels::store($businessId, 'whatsapp', $data['phone_number_id'], [
                'name' => Str::limit(($info['verified_name'] ?? 'WhatsApp').' '.($info['display_phone_number'] ?? ''), 180, ''),
                'access_token' => $token, 'meta' => ['waba_id' => $data['waba_id']], 'token_expires_at' => null,
            ]);
            $this->finish($c, function () use ($driver, $data, $token) {
                $driver->subscribe($data['waba_id'], $token);
                if (! empty($data['code'])) {
                    $driver->register($data['phone_number_id'], $token, $data['pin']);
                }
            });

            return $this->done($c);
        });
    }

    public function settings(Request $request, ChannelConnection $connection)
    {
        $this->owner($request);
        $connection->update(['auto_reply' => $request->boolean('auto_reply')]);

        return $this->back()->with('status', 'Saved.');
    }

    public function destroy(Request $request, ChannelConnection $connection)
    {
        $this->owner($request);
        rescue(fn () => Channels::driver($connection->channel)->disconnect($connection));
        $connection->update(['status' => 'disconnected', 'access_token' => null, 'refresh_token' => null, 'auto_reply' => false, 'last_inbound_at' => null, 'last_outbound_at' => null, 'meta' => null]);
        Cache::forget('channels:live');
        AuditLogger::log('channel.disconnected', null, [], ['channel' => $connection->channel]);

        return $this->back()->with('status', Channels::NAMES[$connection->channel].' disconnected. Past conversations are kept.');
    }

    /** Runs the platform step after saving; a failure is shown on the card rather than hidden. */
    private function finish(ChannelConnection $c, ?\Closure $step = null): void
    {
        try {
            $step && $step();
        } catch (\Throwable $e) {
            report($e);
            $c->update(['status' => 'error', 'last_error' => mb_substr($e instanceof ChannelException ? $e->getMessage() : 'The platform could not be reached.', 0, 500)]);
        }
        AuditLogger::log('channel.connected', null, [], ['channel' => $c->channel]);
    }

    private function done(ChannelConnection $c)
    {
        return $c->status === 'error'
            ? $this->back()->with('error', 'Saved, but the platform refused one step. See the message on the card and connect again.')
            : $this->back()->with('status', Channels::NAMES[$c->channel].' connected. Send it a test message to check it.');
    }

    private function attempt(\Closure $run)
    {
        try {
            return $run();
        } catch (ChannelException $e) {
            return $this->back()->with('error', $e->getMessage());
        } catch (ValidationException $e) {
            return $this->back()->with('error', collect($e->errors())->flatten()->first());
        } catch (\Illuminate\Http\Client\ConnectionException $e) {
            report($e);

            return $this->back()->with('error', 'The platform could not be reached. Try again.');
        }
    }

    private function back()
    {
        return redirect()->route('app.channels.index');
    }

    private function heldPages(Request $request): array
    {
        $held = rescue(fn () => ($raw = $request->session()->get('channel_pages')) ? decrypt($raw) : null, null, false);

        return $held && $held['business'] === $request->user()->business()->id ? $held['pages'] : [];
    }
}
