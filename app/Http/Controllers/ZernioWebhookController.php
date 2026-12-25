<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessZernioEvent;
use App\Services\Channels\ZernioEvents;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ZernioWebhookController extends Controller
{
    public function __invoke(Request $request)
    {
        $raw = $request->getContent();
        abort_unless(ZernioEvents::signed((string) $request->header('webhook-id'), (string) $request->header('webhook-timestamp'),
            (string) $request->header('webhook-signature'), $raw, (string) config('channels.zernio.webhook_secret')), 401, 'Invalid signature');
        abort_unless(is_array(json_decode($raw, true)), 400);

        // Delivery is at least once; the event ID blocks repeats.
        $id = 'zernio:'.mb_substr((string) $request->header('webhook-id'), 0, 80);
        DB::table('webhook_events')->insertOrIgnore(['id' => (string) Str::uuid7(), 'provider' => 'zernio', 'event_id' => $id, 'payload' => $raw, 'created_at' => now(), 'updated_at' => now()]);
        if (DB::table('webhook_events')->where('event_id', $id)->whereNull('processed_at')->exists()) {
            ProcessZernioEvent::dispatch($id);
        }

        return response()->json(['ok' => true]);
    }
}
