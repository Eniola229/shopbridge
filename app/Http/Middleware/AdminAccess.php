<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Response;

/** Runs on every admin-host route: optional IP allow-list, and the admin guard. */
class AdminAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        $allow = config('shopbridge.admin.ip_allowlist');

        if ($allow && ! IpUtils::checkIp((string) $request->ip(), $allow)) {
            abort(403, 'This area is not available from your network.');
        }

        Auth::shouldUse('admin');

        $response = $next($request);
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }
}
