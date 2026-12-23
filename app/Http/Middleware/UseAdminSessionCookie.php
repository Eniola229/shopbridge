<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** The admin panel keeps its own session cookie, apart from the customer one. Runs before the session starts. */
class UseAdminSessionCookie
{
    public function handle(Request $request, Closure $next): Response
    {
        $host = config('shopbridge.admin_host');

        if ($host ? $request->getHost() === $host : $request->is('admin', 'admin/*')) {
            config(['session.cookie' => 'shopbridge_admin_session']);
        }

        return $next($request);
    }
}
