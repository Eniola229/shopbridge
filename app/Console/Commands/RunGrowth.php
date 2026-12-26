<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Growth\Automations;
use App\Services\Growth\Campaigns;
use App\Services\Growth\Newsletters;
use App\Services\Notify\Notifier;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class RunGrowth extends Command
{
    protected $signature = 'shopbridge:growth';

    protected $description = 'Send due automations, campaigns, newsletters and broadcasts';

    public function handle(Automations $automations, Campaigns $campaigns, Newsletters $newsletters, Notifier $notifier): int
    {
        foreach ([fn () => $automations->run(), fn () => $campaigns->run(), fn () => $newsletters->run(), fn () => $this->broadcasts($notifier)] as $job) {
            try {
                $job();
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return self::SUCCESS;
    }

    private function broadcasts(Notifier $notifier): void
    {
        foreach (DB::table('notification_broadcasts')->whereNull('sent_at')->where('scheduled_at', '<=', now())->get() as $b) {
            if (! DB::table('notification_broadcasts')->where('id', $b->id)->whereNull('sent_at')->update(['sent_at' => now()])) {
                continue;
            }
            [$kind, $value] = explode(':', $b->audience.':');
            $users = User::where('status', 'active')->whereNotNull('email_verified_at')
                ->when($kind === 'plan', fn ($q) => $q->whereIn('id', DB::table('businesses')->where('plan_id', $value)->select('owner_id')))
                ->when($kind === 'country', fn ($q) => $q->where('country', strtoupper($value)));
            $count = 0;
            foreach ($users->lazyById(200) as $u) {
                // A broadcast is news, not a receipt: email only to those who accept marketing.
                $notifier->send($u, 'broadcast', $b->title, $b->body, $b->url, $b->email && $u->marketing_opt_in, $b->id, (bool) $b->popup);
                $count++;
            }
            DB::table('notification_broadcasts')->where('id', $b->id)->update(['recipients' => $count]);
        }
    }
}
