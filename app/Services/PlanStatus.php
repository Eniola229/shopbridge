<?php

namespace App\Services;

use App\Models\Plan;
use App\Services\Billing\BachsClient;
use Illuminate\Support\Facades\DB;

/** Has this shop's plan expired? Same rule as RequirePlan, for pages that customers see. */
class PlanStatus
{
    public static function lapsed(string $business): bool
    {
        // Without payment keys or plans nobody could subscribe, so nothing is shut.
        if (! app(BachsClient::class)->configured() || ! Plan::where('active', true)->exists()) {
            return false;
        }

        return DB::table('businesses')->whereIn('id', [$business, PlanLimits::root($business)])->whereNull('plan_id')->exists();
    }
}
