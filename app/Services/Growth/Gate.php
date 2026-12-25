<?php

namespace App\Services\Growth;

use App\Models\Plan;
use App\Services\Billing\BachsClient;
use App\Services\Features;
use Illuminate\Support\Facades\DB;

/** May this shop run a growth feature right now? Used by pages, actions and scheduled jobs alike. */
class Gate
{
    public static function why(string $businessId, string $feature): ?string
    {
        $business = DB::table('businesses')->where('id', $businessId)->whereNull('deleted_at')->first();
        // A lapsed account pauses campaigns and automated messages; its data stays.
        if (! $business || (! $business->plan_id && app(BachsClient::class)->configured() && Plan::where('active', true)->exists())) {
            return 'Choose a plan to use this.';
        }
        $state = app(Features::class)->for($feature, $businessId);

        return $state['enabled'] ? null : ($state['message'] ?? 'Your plan does not include this. Upgrade your plan to use it.');
    }

    public static function allows(string $businessId, string $feature): bool
    {
        return self::why($businessId, $feature) === null;
    }
}
