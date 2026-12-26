<?php

namespace App\Services\Commerce;

use App\Services\Features;
use App\Services\PlanLimits;
use App\Services\PlanStatus;

/** One plan check for code that has no signed-in user (store page, orders, scheduler). */
class Gate
{
    public static function allows(string $businessId, string $feature): bool
    {
        return ! PlanStatus::lapsed($businessId)
            && app(Features::class)->for($feature, PlanLimits::root($businessId))['enabled'];
    }
}
