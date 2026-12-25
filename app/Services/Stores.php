<?php

namespace App\Services;

use App\Services\Billing\BachsClient;
use Illuminate\Support\Facades\DB;

/** How many shops a person may own, and which plan covers the extra ones. */
class Stores
{
    public function __construct(private Features $features, private BachsClient $bachs)
    {
    }

    /** @return array{used: int, limit: ?int, payer: ?object, canAdd: bool} A null limit means no limit. */
    public function allowance(string $userId): array
    {
        $owned = DB::table('businesses')->join('business_members', 'business_members.business_id', '=', 'businesses.id')
            ->where('business_members.user_id', $userId)->where('role', 'owner')->whereNull('businesses.deleted_at')
            ->get(['businesses.id', 'businesses.plan_id', 'businesses.covered_by']);

        $payer = null;
        $limit = 0;
        foreach ($owned->whereNotNull('plan_id')->whereNull('covered_by') as $business) {
            $state = $this->features->for('stores', $business->id);
            $max = $state['enabled'] ? ($state['limit'] ?? PHP_INT_MAX) : 0;
            if (! $payer || $max > $limit) {
                [$payer, $limit] = [$business, $max];
            }
        }
        // No plan anywhere: one shop, unless payments are not set up yet (the plan gate is open then).
        if (! $payer) {
            $limit = $this->bachs->configured() ? 1 : PHP_INT_MAX;
        }

        return ['used' => $owned->count(), 'limit' => $limit === PHP_INT_MAX ? null : $limit, 'payer' => $payer, 'canAdd' => $owned->count() < $limit];
    }

    /** Copies the paying business's plan (or the lack of one) to the shops it covers. */
    public static function sync(string $payerId): void
    {
        $plan = DB::table('businesses')->where('id', $payerId)->value('plan_id');
        DB::table('businesses')->where('covered_by', $payerId)->update(['plan_id' => $plan]);
    }
}
