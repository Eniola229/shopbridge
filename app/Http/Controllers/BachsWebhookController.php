<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessBachsEvent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class BachsWebhookController extends Controller
{
    public function __invoke(Request $request)
    {
        $raw = $request->getContent();
        abort_unless($this->signed((string) $request->header('X-Bachs-Signature-V2'), $raw), 400, 'Invalid signature');
        $event = json_decode($raw, true);
        abort_unless(is_array($event) && ! empty($event['id']) && ! empty($event['type']), 400);

        DB::table('webhook_events')->insertOrIgnore(['id' => (string) Str::uuid7(), 'provider' => 'bachs', 'event_id' => $event['id'], 'payload' => $raw, 'created_at' => now(), 'updated_at' => now()]);
        // Sent again only while unprocessed, so a redelivery can rescue a failed one.
        if (DB::table('webhook_events')->where('event_id', $event['id'])->whereNull('processed_at')->exists()) {
            ProcessBachsEvent::dispatch($event['id']);
        }

        return response()->json(['ok' => true]);
    }

    /** "t=...,v1=..." where v1 is HMAC-SHA256 of "{t}.{raw body}". */
    private function signed(string $header, string $raw): bool
    {
        $time = 0;
        $given = [];
        foreach (explode(',', $header) as $part) {
            [$k, $v] = array_pad(explode('=', trim($part), 2), 2, '');
            $k === 't' ? $time = (int) $v : ($k === 'v1' ? $given[] = $v : null);
        }
        if (abs(time() - $time) > 300) {
            return false;
        }
        foreach (config('billing.bachs.webhook_secrets') as $secret) {
            foreach ($given as $signature) {
                if (hash_equals(hash_hmac('sha256', $time.'.'.$raw, $secret), $signature)) {
                    return true;
                }
            }
        }

        return false;
    }
}
