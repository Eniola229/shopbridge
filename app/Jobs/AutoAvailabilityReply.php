<?php

namespace App\Jobs;

use App\Models\Message;
use App\Services\AvailabilityChecker;
use App\Services\Billing\BachsClient;
use App\Services\Channels\ChatMedia;
use App\Services\Channels\Outbox;
use App\Services\PlanLimits;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;

/** Answers "do you have this?" for a photo or link, from the shop's own records. */
class AutoAvailabilityReply implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public function __construct(public string $messageId)
    {
    }

    public function handle(AvailabilityChecker $checker, PlanLimits $limits, ChatMedia $media, Outbox $outbox): void
    {
        $m = Message::withoutGlobalScope('business')->find($this->messageId);
        $to = $m?->conversation()->withoutGlobalScope('business')->first();
        $c = $to?->channelConnection()->withoutGlobalScope('business')->first();
        if (! $c || ! $c->auto_reply || $to->mode !== 'auto' || $c->status !== 'active' || \App\Services\Channels\Channels::block($c)) {
            return;
        }
        // A business that has lapsed gets its messages but no automatic answers.
        if (app(BachsClient::class)->configured() && DB::table('businesses')->where('id', $m->business_id)->whereNull('plan_id')->exists()) {
            return;
        }
        // Everything read below is limited to this business.
        app()->instance('tenancy.business', $m->business_id);
        try {
            preg_match('~https?://\S+~i', (string) $m->body, $link);
            if (! $m->media_key && ! $link) {
                return;
            }
            $limits->reserve($m->business_id, 'availability_checks');
            try {
                $result = $checker->check($m->media_key ? $checker->image($media->bytes($m)) : $checker->inputFromLink(rtrim($link[0], '.,)')));
            } catch (\Throwable $e) {
                $limits->refund($m->business_id, 'availability_checks');
                throw $e;
            }
            // A person may have taken over while the AI was looking.
            if ($to->refresh()->mode !== 'auto') {
                return;
            }
            $text = $result['message'];
            if (! $result['sure']) {
                foreach ($result['matches'] as $match) {
                    $text .= "\n".$match['name'].': '.$match['detail'];
                }
            }
            $outbox->send($to, 'assistant', null, mb_strcut($text, 0, 990));
        } catch (\Throwable $e) {
            report($e);
            $outbox->note($to, 'The assistant could not answer this one. Please reply yourself.');
        } finally {
            app()->forgetInstance('tenancy.business');
        }
    }
}
