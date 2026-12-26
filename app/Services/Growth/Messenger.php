<?php

namespace App\Services\Growth;

use App\Mail\MarketingMail;
use App\Models\Conversation;
use App\Models\Customer;
use App\Services\Channels\ChannelException;
use App\Services\Channels\Outbox;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;

/** One automated message to one customer: by chat while the platform allows it, otherwise by email. */
class Messenger
{
    public function __construct(private Outbox $outbox)
    {
    }

    /**
     * @param  'auto'|'email'|'chat'  $via
     * @param  bool  $promotion  promotions need the customer's recorded agreement
     * @return array{status: string, channel: ?string, reason: ?string, message_id: ?string}
     */
    public function send(Customer $c, string $subject, string $body, bool $promotion, string $via = 'auto'): array
    {
        $no = fn (string $why) => ['status' => 'skipped', 'channel' => null, 'reason' => $why, 'message_id' => null];
        $chat = Conversation::withoutGlobalScope('business')->where('business_id', $c->business_id)->where('customer_id', $c->id)->where('channel', '!=', 'web')->orderByDesc('last_inbound_at')->first();
        // A customer who wrote STOP is opted out for good.
        if ($chat && $c->marketing_opt_out_at === null && DB::table('messages')->where('conversation_id', $chat->id)->where('direction', 'in')->whereIn(DB::raw('lower(trim(body))'), ['stop', 'unsubscribe'])->exists()) {
            $c->forceFill(['marketing_opt_out_at' => now()])->save();
        }
        if ($c->marketing_opt_out_at) {
            return $no('Opted out');
        }
        if ($promotion && ! $c->marketing_consent_at) {
            return $no('Has not agreed to marketing');
        }

        if ($promotion && $c->email && DB::table('suppressions')->where('email', strtolower($c->email))->exists()) {
            return $no('This address unsubscribed or bounced');
        }

        $reason = 'No way to reach this customer';
        if ($via !== 'email' && $chat) {
            try {
                $this->outbox->send($chat, 'assistant', null, $body);

                return ['status' => 'sent', 'channel' => 'chat', 'reason' => null, 'message_id' => null];
            } catch (ChannelException $e) {
                $reason = $e->getMessage(); // closed window, plan or disconnected channel
            }
        }
        if ($via !== 'chat' && $c->email) {
            $business = DB::table('businesses')->where('id', $c->business_id)->value('name');
            $sent = Mail::to($c->email)->send(new MarketingMail($business, $subject, $body, URL::signedRoute('unsubscribe.customer', ['id' => $c->id])));

            return $sent ? ['status' => 'sent', 'channel' => 'email', 'reason' => null, 'message_id' => $sent->getMessageId()] : $no('Address is on the suppression list');
        }

        return $no($reason);
    }
}
