<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Enforces the numbers. Code never checks plan names. */
class PlanLimits
{
    public function __construct(private Features $features)
    {
    }

    /** The shop that pays for this one, or the shop itself. */
    public static function root(string $businessId): string
    {
        return DB::table('businesses')->where('id', $businessId)->value('covered_by') ?? $businessId;
    }

    /** @return array<int, string> every shop sharing one plan's limits */
    public static function pool(string $businessId): array
    {
        $root = self::root($businessId);

        return DB::table('businesses')->whereNull('deleted_at')
            ->where(fn ($q) => $q->where('id', $root)->orWhere('covered_by', $root))->pluck('id')->all();
    }

    /** Rows of a tenant model across all the shops sharing the current shop's plan. */
    public static function count(string $model): int
    {
        return $model::withoutGlobalScope('business')->whereIn('business_id', self::pool(auth('web')->user()->business()->id))->count();
    }

    /** Null means no limit; a feature that is off has a limit of 0. */
    public function limit(string $feature, ?string $businessId = null): ?int
    {
        return $this->features->for($feature, $businessId ?? auth('web')->user()?->business()->id)['limit'];
    }

    /** Why this shop's plan does not allow a platform (channel_* feature), or null when it does. */
    public function platformBlock(string $businessId, string $channel): ?string
    {
        $state = $this->features->for($channel === 'web' ? 'web_chat' : 'channel_'.$channel, $businessId);

        return $state['enabled'] ? null : ($state['message'] ?? 'Your plan does not include '.\App\Services\Channels\Channels::name($channel).'. Upgrade your plan to use it.');
    }

    /** Why a new connection may not start: platform not in the plan, or the connected channels limit is reached. */
    public function connectBlock(string $businessId, string $channel): ?string
    {
        if ($why = $this->platformBlock($businessId, $channel)) {
            return $why;
        }
        $state = $this->features->for('channels', $businessId);
        if (! $state['enabled']) {
            return $state['message'] ?? 'Your plan does not include connected channels. Upgrade your plan to use them.';
        }
        $used = DB::table('channel_connections')->where('business_id', $businessId)->where('status', '!=', 'disconnected')->whereNotIn('channel', [$channel, 'web'])->count();

        return $state['limit'] !== null && $used >= $state['limit'] ? 'You have reached your plan’s limit of '.$state['limit'].' connected channels. Upgrade your plan or disconnect one.' : null;
    }

    public function ensureEnabled(string $feature, string $field, ?string $businessId = null): void
    {
        $state = $this->features->for($feature, $businessId ?? auth('web')->user()?->business()->id);
        if (! $state['enabled']) {
            throw ValidationException::withMessages([$field => $state['message'] ?? 'Your plan does not include this.']);
        }
    }

    public function ensureRoom(string $feature, int $current, string $field, int $adding = 1): void
    {
        $this->ensureEnabled($feature, $field);
        $limit = $this->limit($feature);
        if ($limit !== null && $current + $adding > $limit) {
            throw ValidationException::withMessages([$field => 'Your plan allows '.$limit.'. Remove one or change plan.']);
        }
    }

    /** Takes one use of a monthly allowance. */
    public function reserve(string $businessId, string $feature): void
    {
        $this->ensureEnabled($feature, 'check', $businessId);
        $businessId = self::root($businessId); // one counter for all shops
        $limit = $this->limit($feature, $businessId) ?? PHP_INT_MAX;
        $row = ['business_id' => $businessId, 'feature' => $feature, 'period' => now()->format('Y-m')];
        DB::table('usage_counters')->insertOrIgnore($row + ['used' => 0]);
        // One conditional update, so parallel requests cannot pass the limit.
        if (! DB::table('usage_counters')->where($row)->where('used', '<', $limit)->increment('used')) {
            throw ValidationException::withMessages(['check' => 'You have used this month’s '.$limit.' checks.']);
        }
    }

    /**
     * The key of the current allowance period, at most 7 characters: the billing month of the
     * paying account, or the calendar month when there is no subscription.
     */
    public function period(string $businessId, string $feature, int $back = 0): string
    {
        if ($feature === 'videos_per_day') {
            return 'd'.now()->subDays($back)->format('ymd');
        }
        $start = DB::table('subscriptions')->where('business_id', self::root($businessId))->whereIn('status', \App\Models\Subscription::LIVE)->max('current_period_start');
        if (! $start) {
            return now()->startOfMonth()->subMonthsNoOverflow($back)->format('Y-m');
        }
        $start = \Illuminate\Support\Carbon::parse($start);
        // Yearly plans still reset every month, counted from the day the period began.
        $months = max(0, (int) floor($start->diffInMonths(now())));

        return 'b'.$start->addMonthsNoOverflow($months - $back)->format('ymd');
    }

    /** The plan's number for this period, plus last period's unused video seconds when the admin allows it. */
    public function allowance(string $businessId, string $feature): ?int
    {
        $limit = $this->limit($feature, self::root($businessId));
        if ($limit !== null && $feature === 'video_seconds_per_month' && \App\Models\Setting::bool('ai.video_rollover')) {
            $before = DB::table('usage_counters')->where(['business_id' => self::root($businessId), 'feature' => $feature, 'period' => $this->period($businessId, $feature, 1)])->value('used');
            $limit += $before === null ? 0 : max(0, $limit - (int) $before);
        }

        return $limit;
    }

    public function used(string $businessId, string $feature): int
    {
        return (int) DB::table('usage_counters')->where(['business_id' => self::root($businessId), 'feature' => $feature, 'period' => $this->period($businessId, $feature)])->value('used');
    }

    /** Takes several units at once. Returns the period they were taken from. */
    public function take(string $businessId, string $feature, int $amount): string
    {
        $state = $this->features->for($feature, $businessId);
        if (! $state['enabled']) {
            throw new \App\Services\Ai\AiBlocked($state['message'] ?? 'Your plan does not include this. Upgrade to use it.');
        }
        $limit = $this->allowance($businessId, $feature);
        $period = $this->period($businessId, $feature);
        $row = ['business_id' => self::root($businessId), 'feature' => $feature, 'period' => $period];
        DB::table('usage_counters')->insertOrIgnore($row + ['used' => 0]);
        $q = DB::table('usage_counters')->where($row);
        if ($limit !== null) {
            $q->where('used', '<=', $limit - $amount);
        }
        if (($limit !== null && $limit < $amount) || ! $q->increment('used', $amount)) {
            $name = DB::table('features')->where('key', $feature)->value('name') ?? $feature;
            throw new \App\Services\Ai\AiBlocked($name.': '.max(0, $limit - (int) DB::table('usage_counters')->where($row)->value('used')).' of '.$limit.' left, and this needs '.$amount.'. Upgrade your plan for more.');
        }

        return $period;
    }

    public function adjust(string $businessId, string $feature, string $period, int $by): void
    {
        $q = DB::table('usage_counters')->where(['business_id' => $businessId, 'feature' => $feature, 'period' => $period]);
        if ($by > 0) {
            $q->increment('used', $by);
        } elseif ($by < 0) {
            $have = (int) (clone $q)->lockForUpdate()->value('used');
            $q->update(['used' => max(0, $have + $by)]);
        }
    }

    public function refund(string $businessId, string $feature): void
    {
        $businessId = self::root($businessId);
        DB::table('usage_counters')->where(['business_id' => $businessId, 'feature' => $feature, 'period' => now()->format('Y-m')])->where('used', '>', 0)->decrement('used');
    }

    /** Checks a new file against both the largest-file and total-storage limits. */
    public function ensureStorage(string $businessId, int $bytes): void
    {
        $max = $this->limit('max_file_mb', $businessId);
        abort_if($max !== null && $bytes > $max * 1048576, 422, 'Your plan allows files up to '.$max.' MB.');
        $total = $this->limit('storage_gb', $businessId);
        if ($total !== null) {
            $used = (int) DB::table('uploads')->whereIn('business_id', self::pool($businessId))->sum('size') + (int) DB::table('product_files')->whereIn('business_id', self::pool($businessId))->sum('size');
            abort_if($used + $bytes > $total * 1073741824, 422, 'Your plan’s '.$total.' GB of storage is full.');
        }
    }
}
