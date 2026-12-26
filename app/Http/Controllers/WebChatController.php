<?php

namespace App\Http\Controllers;

use App\Models\Business;
use App\Models\ChannelConnection;
use App\Models\Conversation;
use App\Models\Message;
use App\Services\Channels\Ingest;
use App\Services\Commerce\Gate;
use App\Services\Commerce\Selling;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Public and without a session, because it runs in a frame on other websites. A visitor is known only
 * by a random token kept in their own browser; we store its hash.
 */
class WebChatController extends Controller
{
    public function frame(Request $request, string $business)
    {
        [$shop] = $this->open($business);
        $languages = Selling::languages($business);
        app()->setLocale(in_array($request->query('lang'), $languages, true) ? $request->query('lang') : ($request->getPreferredLanguage($languages) ?: 'en'));

        return view('site.chat', ['shop' => $shop]);
    }

    public function messages(Request $request, string $business)
    {
        [, $connection] = $this->open($business);
        $to = $this->conversation($connection, $request);

        return response()->json(['messages' => $to ? $this->history($to) : []]);
    }

    public function send(Request $request, string $business, Ingest $ingest)
    {
        [, $connection] = $this->open($business);
        $data = $request->validate(['text' => ['required', 'string', 'max:1000'], 'id' => ['required', 'uuid']]);
        $to = $this->conversation($connection, $request);
        $token = null;

        if ($to) {
            $this->limit('chat-minute:'.$to->id, 8, 60);
            $this->limit('chat-day:'.$to->id, 100, 86400);
            $contact = $to->contact_id;
        } else {
            // Each new chat can use one of the shop's AI conversations, so strangers cannot open many.
            $this->limit('chat-new:'.$business.':'.$request->ip(), 3, 3600);
            $this->limit('chat-new-shop:'.$business, 100, 86400);
            $token = Str::random(48);
            $contact = 'web_'.hash('sha256', $token);
        }
        $ingest->message($connection, ['contact' => $contact, 'alt' => null, 'phone' => null, 'name' => 'Website visitor '.substr($contact, -4),
            'conversation' => null, 'id' => 'web-in-'.$data['id'], 'kind' => 'text', 'text' => trim($data['text']), 'echo' => false, 'media' => null, 'at' => time()]);

        $to = Conversation::where(['channel_connection_id' => $connection->id, 'contact_id' => $contact])->firstOrFail();

        return response()->json(['token' => $token, 'messages' => $this->history($to)]);
    }

    /** @return array{0: Business, 1: ChannelConnection} */
    private function open(string $business): array
    {
        app()->instance('tenancy.business', $business);
        $shop = Business::find($business);
        $connection = ChannelConnection::where(['channel' => 'web', 'status' => 'active'])->first();
        abort_unless($shop && $connection && Gate::allows($business, 'web_chat'), 404);

        return [$shop, $connection];
    }

    private function conversation(ChannelConnection $c, Request $request): ?Conversation
    {
        $token = (string) $request->header('X-Chat-Token');

        return strlen($token) === 48 ? Conversation::where(['channel_connection_id' => $c->id, 'contact_id' => 'web_'.hash('sha256', $token)])->first() : null;
    }

    /** Team notes are never included. */
    private function history(Conversation $to): array
    {
        return Message::where('conversation_id', $to->id)->where('sender', '!=', 'system')->where('status', '!=', 'failed')
            ->orderByDesc('id')->limit(50)->get()->reverse()->values()
            ->map(fn ($m) => ['id' => $m->id, 'mine' => $m->direction === 'in', 'text' => (string) $m->body])->all();
    }

    private function limit(string $key, int $max, int $seconds): void
    {
        abort_if(RateLimiter::tooManyAttempts($key, $max), 429, 'Too many messages. Please wait a little.');
        RateLimiter::hit($key, $seconds);
    }
}
