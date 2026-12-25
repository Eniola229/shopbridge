<?php

namespace App\Services\Ai;

use App\Models\Admin;
use App\Models\Setting;
use App\Services\PlanLimits;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Reserve before an AI job, settle on what was really used. Holds the plan allowance
 * and the money caps together, so parallel requests cannot pass either.
 */
class Spend
{
    public function __construct(private PlanLimits $limits)
    {
    }

    /** USD caps as set in Admin > AI. Null means not set. */
    public static function caps(): array
    {
        return Setting::json('ai.caps') + ['platform_day' => null, 'platform_month' => null, 'user_day' => null, 'user_month' => null, 'plan' => []];
    }

    /**
     * @param  ?string  $feature  plan allowance to take from, or null for money only
     * @return string reservation id
     */
    public function reserve(?string $businessId, ?string $feature, int $amount, int $micros): string
    {
        if (Setting::bool('ai.kill')) {
            throw new AiBlocked('AI is switched off at the moment.');
        }
        $root = $businessId ? PlanLimits::root($businessId) : null;

        return DB::transaction(function () use ($businessId, $root, $feature, $amount, $micros) {
            $period = null;
            if ($feature && $root) {
                $period = $this->limits->take($businessId, $feature, $amount);
            }
            $keys = $this->takeMoney($root, $micros);
            $id = (string) Str::orderedUuid();
            DB::table('ai_reservations')->insert(['id' => $id, 'business_id' => $root, 'feature' => $period ? $feature : null, 'period' => $period,
                'amount' => $amount, 'cost_micros' => $micros, 'spend_keys' => json_encode($keys), 'status' => 'reserved', 'created_at' => now(), 'updated_at' => now()]);

            return $id;
        });
    }

    /** Swaps the reserved figures for the real ones. Running it twice changes nothing. */
    public function settle(string $id, int $amount, int $micros): void
    {
        DB::transaction(function () use ($id, $amount, $micros) {
            $r = DB::table('ai_reservations')->where('id', $id)->lockForUpdate()->first();
            if (! $r || $r->status !== 'reserved') {
                return;
            }
            if ($r->feature) {
                $this->limits->adjust($r->business_id, $r->feature, $r->period, $amount - (int) $r->amount);
            }
            foreach (json_decode((string) $r->spend_keys, true) ?: [] as [$scope, $period]) {
                $this->move($scope, $period, $micros - (int) $r->cost_micros);
            }
            DB::table('ai_reservations')->where('id', $id)->update(['status' => $amount || $micros ? 'settled' : 'released', 'amount' => $amount, 'cost_micros' => $micros, 'updated_at' => now()]);
        });
    }

    public function release(string $id): void
    {
        $this->settle($id, 0, 0);
    }

    private function move(string $scope, string $period, int $by): void
    {
        $row = DB::table('ai_spend')->where(['scope' => $scope, 'period' => $period]);
        if ($by > 0) {
            $row->increment('micros', $by);
        } elseif ($by < 0) {
            $have = (int) $row->lockForUpdate()->value('micros');
            $row->update(['micros' => max(0, $have + $by)]);
        }
    }

    /** @return list<array{0: string, 1: string}> the counters that were charged */
    private function takeMoney(?string $root, int $micros): array
    {
        $caps = self::caps();
        $scopes = [['platform', $caps['platform_day'], $caps['platform_month'], 'the whole platform']];
        if ($root) {
            $scopes[] = ['user:'.$root, $caps['user_day'], $caps['user_month'], 'your account'];
            if ($plan = DB::table('businesses')->where('id', $root)->value('plan_id')) {
                $scopes[] = ['plan:'.$plan, $caps['plan'][$plan]['day'] ?? null, $caps['plan'][$plan]['month'] ?? null, 'your plan'];
            }
        }
        $keys = [];
        foreach ($scopes as [$scope, $day, $month, $who]) {
            foreach ([[now()->format('Y-m-d'), $day, 'today'], [now()->format('Y-m'), $month, 'this month']] as [$period, $cap, $when]) {
                DB::table('ai_spend')->insertOrIgnore(['scope' => $scope, 'period' => $period, 'micros' => 0]);
                $row = DB::table('ai_spend')->where(['scope' => $scope, 'period' => $period]);
                if ($cap === null) {
                    (clone $row)->increment('micros', $micros);
                } else {
                    $max = (int) round($cap * 1_000_000);
                    // One conditional update. The transaction around us undoes earlier scopes on failure.
                    if (! $micros ? (int) (clone $row)->value('micros') >= $max : ! (clone $row)->where('micros', '<=', $max - $micros)->increment('micros', $micros)) {
                        throw new AiBlocked('The AI spending limit for '.$who.' '.$when.' has been reached.');
                    }
                    $used = (int) (clone $row)->value('micros');
                    if ($max > 0 && $used >= $max * 0.8) {
                        DB::afterCommit(fn () => $this->warn($scope, $period, $used, $max));
                    }
                }
                $keys[] = [$scope, $period];
            }
        }

        return $keys;
    }

    private function warn(string $scope, string $period, int $used, int $max): void
    {
        if (! Cache::add('ai-cap-warned:'.$scope.':'.$period, 1, now()->addDays(40))) {
            return;
        }
        $line = sprintf('AI spending for %s in %s has reached $%.2f of the $%.2f cap.', $scope, $period, $used / 1e6, $max / 1e6);
        foreach (Admin::all()->filter(fn ($a) => ! $a->isSuspended() && $a->hasPermission('ai.manage')) as $admin) {
            rescue(fn () => Mail::to($admin->email)->queue(new \App\Mail\AiCapMail($line, route('admin.ai.usage'))));
        }
    }
}
