<?php

namespace App\Http\Middleware;

use App\Models\Plan;
use App\Models\Subscription;
use App\Services\Billing\BachsClient;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Every business must have a plan before using the app. */
class RequirePlan
{
    private const OPEN = ['app.billing.*', 'app.profile', 'app.profile.*', 'app.two-factor.*', 'app.team.switch'];

    public function handle(Request $request, Closure $next)
    {
        if ($request->routeIs(...self::OPEN)) {
            return $next($request);
        }
        $business = $request->user()->business()->id;
        // Applies to every business without a plan, however old the account is.
        $blocked = DB::table('businesses')->where('id', $business)->whereNull('plan_id')->exists()
            // Without payment keys nobody could pass, so the gate stays open.
            && app(BachsClient::class)->configured() && Plan::where('active', true)->exists();
        // Just paid and waiting for the webhook: setup and logo upload stay open, paid limits do not.
        if ($blocked && $request->routeIs('app.setup', 'app.setup.*', 'app.uploads.*', 'app.assets')
            && Subscription::where('business_id', $business)->where('status', 'pending')->where('created_at', '>=', now()->subHours(2))->exists()) {
            $blocked = false;
        }
        if (! $blocked) {
            return $next($request);
        }
        // Someone who subscribed before can still read their data; they cannot change anything.
        $payer = DB::table('businesses')->where('id', $business)->value('covered_by') ?? $business;
        $hadPlan = Subscription::where('business_id', $payer)->where('status', '!=', 'pending')->exists();
        if ($hadPlan && $request->isMethod('get')) {
            return $next($request);
        }

        return redirect()->route('app.billing.plans')->with('error', 'Choose a plan to continue.');
    }
}
