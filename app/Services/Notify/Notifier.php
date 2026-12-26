<?php

namespace App\Services\Notify;

use App\Mail\NoticeMail;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/** In-app, push and email notices for the people who use Shopbridge. */
class Notifier
{
    public function __construct(private WebPush $push)
    {
    }

    public static function prefs(User $u): array
    {
        return (json_decode((string) $u->notify_prefs, true) ?: []) + ['reminders' => true, 'email' => true, 'push' => true, 'quiet_from' => 21, 'quiet_to' => 8];
    }

    public static function quiet(User $u, ?Carbon $at = null): bool
    {
        $p = self::prefs($u);
        $hour = (int) ($at ?? now())->copy()->setTimezone($u->timezone ?: 'UTC')->format('G');
        [$from, $to] = [(int) $p['quiet_from'], (int) $p['quiet_to']];

        return $from === $to ? false : ($from < $to ? $hour >= $from && $hour < $to : $hour >= $from || $hour < $to);
    }

    public function send(User $u, string $type, string $title, string $body, ?string $url = null, bool $email = false, ?string $broadcast = null, bool $popup = false): void
    {
        DB::table('app_notifications')->insert(['id' => (string) Str::orderedUuid(), 'user_id' => $u->id, 'type' => $type, 'title' => Str::limit($title, 117), 'body' => Str::limit($body, 297),
            'url' => $url, 'broadcast_id' => $broadcast, 'popup' => $popup, 'created_at' => now(), 'updated_at' => now()]);
        $p = self::prefs($u);
        if ($p['push'] && ! self::quiet($u)) {
            rescue(fn () => $this->push->ping($u->id));
        }
        if ($email && $p['email'] && $u->email_verified_at) {
            rescue(fn () => Mail::to($u->email)->queue(new NoticeMail($title, $body, $url)));
        }
    }

    /**
     * Reminders built from what the account has actually not done. At most one a day per person,
     * the same one at most three times and three days apart, never in their quiet hours.
     */
    public function remind(User $u): ?string
    {
        if (! self::prefs($u)['reminders'] || self::quiet($u) || DB::table('app_notifications')->where('user_id', $u->id)->where('type', 'like', 'remind:%')->where('created_at', '>=', now()->subDay())->exists()) {
            return null;
        }
        $business = DB::table('business_members')->where('user_id', $u->id)->where('role', 'owner')->value('business_id');
        if (! $business) {
            return null;
        }
        foreach ($this->pending($business) as $key => $route) {
            $seen = DB::table('app_notifications')->where('user_id', $u->id)->where('type', 'remind:'.$key);
            if ((clone $seen)->count() >= 3 || (clone $seen)->where('created_at', '>=', now()->subDays(3))->exists()) {
                continue;
            }
            $t = DB::table('notification_templates')->where('key', $key)->where('enabled', true)->first();
            if (! $t) {
                continue;
            }
            $help = $t->help_slug ? ' Guide: Help > '.DB::table('contents')->where(['type' => 'help', 'slug' => $t->help_slug])->value('title') : '';
            $this->send($u, 'remind:'.$key, $t->title, $t->body.$help, route($route, [], false), in_array($key, ['subscription', 'setup'], true));

            return $key;
        }

        return null;
    }

    /** @return array<string, string> what is still to do, most urgent first => where to do it */
    private function pending(string $business): array
    {
        $has = fn (string $table) => DB::table($table)->where('business_id', $business);
        $checks = [
            'subscription' => [DB::table('subscriptions')->where('business_id', $business)->whereIn('status', ['past_due', 'cancel_at_period_end'])->exists(), 'app.billing.plans'],
            'ai_limit' => [$this->nearLimit($business), 'app.billing.plans'],
            'product' => [! $has('products')->exists(), 'app.products.create'],
            'payments' => [! $has('connections')->exists(), 'app.connections.index'],
            'channel' => [! $has('channel_connections')->where('status', 'active')->exists(), 'app.channels.index'],
            'shipping' => [$has('products')->where('type', 'physical')->exists() && ! DB::table('businesses')->where('id', $business)->whereNotNull('delivery_zones')->exists(), 'app.business.edit'],
            'ai_agent' => [$has('channel_connections')->exists() && ! str_contains((string) DB::table('businesses')->where('id', $business)->value('ai_settings'), '"agent":true'), 'app.assistant.index'],
        ];

        return collect($checks)->filter(fn ($c) => $c[0])->map(fn ($c) => $c[1])->all();
    }

    private function nearLimit(string $business): bool
    {
        $limits = app(\App\Services\PlanLimits::class);
        foreach (['ai_conversations', 'ai_images', 'video_seconds_per_month'] as $feature) {
            $limit = $limits->limit($feature, \App\Services\PlanLimits::root($business));
            if ($limit && $limits->used($business, $feature) >= 0.8 * $limit) {
                return true;
            }
        }

        return false;
    }
}
