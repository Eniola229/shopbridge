<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/** An admin viewing as a user can look but not change anything. */
class ReadOnlyImpersonation
{
    public function handle(Request $request, Closure $next)
    {
        if ($request->hasSession() && $request->session()->has('impersonator') && ! $request->isMethodSafe() && ! $request->routeIs('impersonate.stop', 'logout')) {
            return back()->with('error', 'You are viewing as this user, so changes are turned off.');
        }

        return $next($request);
    }
}
