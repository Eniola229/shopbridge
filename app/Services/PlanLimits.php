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
