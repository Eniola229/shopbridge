<?php

namespace App\Http\Middleware;

use App\Services\Features;
use App\Services\PlanLimits;
use App\Services\StoreSlug;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;

/** On a merchant's own domain, only their store pages exist. Runs before the session starts. */
class CustomDomain
{
    public function handle(Request $request, Closure $next)
    {
        $host = strtolower($request->getHost());
        if ($host === strtolower((string) parse_url(config('app.url'), PHP_URL_HOST)) || $request->is('up')) {
            return $next($request);
        }
        $business = DB::table('custom_domains')->where('hostname', $host)->value('business_id');
        if ($business) {
            abort_unless(app(Features::class)->for('custom_domain', PlanLimits::root($business))['enabled'], 404);
        } else {
            $base = strtolower((string) config('shopbridge.store_domain'));
            $label = $base !== '' && str_ends_with($host, '.'.$base) ? substr($host, 0, -strlen($base) - 1) : null;
            if ($label === null || in_array($label, StoreSlug::RESERVED, true)) {
                return $next($request);
            }
            $business = DB::table('businesses')->where('slug_store', $label)->whereNull('deleted_at')->value('id');
            abort_unless($business, 404);
        }
        // No sign-in, admin or other merchant's store on a customer's domain.
        abort_unless($request->path() === '/' || $request->is('shop/'.$business, 'shop/'.$business.'/*', 'track/'.$business, 'track/'.$business.'/*', 'pay/*', 'chat/'.$business, 'chat/'.$business.'/*'), 404);
        $request->attributes->set('custom_shop', $business);
        config(['session.domain' => null]);
        // Keeps the port and http on a local computer; https wherever the site is set to https.
        $scheme = $request->isSecure() || config('shopbridge.scheme') === 'https' ? 'https' : 'http';
        URL::forceRootUrl($scheme.'://'.$request->getHttpHost());
        URL::forceScheme($scheme);

        return $next($request);
    }
}
