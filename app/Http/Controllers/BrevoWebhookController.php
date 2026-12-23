<?php

namespace App\Http\Controllers;

use App\Models\EmailMessage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Delivery events from Brevo. Protected by a secret token in the webhook URL (?token=...). */
class BrevoWebhookController extends Controller
{
    public function __invoke(Request $request)
    {
        $secret = (string) config('services.brevo.webhook_token');
        abort_unless($secret !== '' && hash_equals($secret, (string) $request->query('token')), 403);

        $payload = $request->except('token');
        $event = (string) ($payload['event'] ?? '');
        $messageId = (string) ($payload['message-id'] ?? '');
        $email = strtolower((string) ($payload['email'] ?? ''));
        $eventId = hash('sha256', $event.'|'.$messageId.'|'.$email.'|'.($payload['ts_event'] ?? ''));

        $new = DB::table('webhook_events')->insertOrIgnore([
            'id' => (string) Str::uuid7(), 'provider' => 'brevo', 'event_id' => $eventId,
            'payload' => json_encode($payload), 'created_at' => now(), 'updated_at' => now(),
        ]);

        if ($new && $event !== '') {
            EmailMessage::where('message_id', $messageId)->where('recipient', $email)->update(['status' => mb_substr($event, 0, 30)]);
            if (in_array($event, ['hard_bounce', 'spam', 'complaint', 'unsubscribed', 'blocked'], true) && $email !== '') {
                DB::table('suppressions')->insertOrIgnore(['id' => (string) Str::uuid7(), 'email' => $email, 'reason' => $event, 'created_at' => now(), 'updated_at' => now()]);
            }
        }

        return response()->json(['ok' => true]);
    }
}
