<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessMetaEvent;
use App\Services\Channels\MetaEvents;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** One callback for WhatsApp, Messenger and Instagram. */
class MetaWebhookController extends Controller
{
    public function verify(Request $request)
    {
        $token = (string) config('channels.meta.verify_token');
        // PHP turns the dots in hub.mode into underscores.
        abort_unless($token !== '' && $request->query('hub_mode') === 'subscribe' && hash_equals($token, (string) $request->query('hub_verify_token')), 403);

        return response((string) $request->query('hub_challenge'), 200)->header('Content-Type', 'text/plain');
    }

    public function receive(Request $request)
    {
        $raw = $request->getContent();
        abort_unless(MetaEvents::signed((string) $request->header('X-Hub-Signature-256'), $raw, [config('channels.meta.app_secret'), config('channels.instagram.app_secret')]), 401, 'Invalid signature');
        abort_unless(is_array(json_decode($raw, true)), 400);

        $id = 'meta:'.hash('sha256', $raw);
        DB::table('webhook_events')->insertOrIgnore(['id' => (string) Str::uuid7(), 'provider' => 'meta', 'event_id' => $id, 'payload' => $raw, 'created_at' => now(), 'updated_at' => now()]);
        if (DB::table('webhook_events')->where('event_id', $id)->whereNull('processed_at')->exists()) {
            ProcessMetaEvent::dispatch($id);
        }

        return response()->json(['ok' => true]);
    }
}
