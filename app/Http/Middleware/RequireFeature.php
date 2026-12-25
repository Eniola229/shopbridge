<?php

namespace App\Http\Middleware;

use App\Services\Features;
use Closure;
use Illuminate\Http\Request;

/** Stops changes through a feature that is paused or not in the plan. Reading existing records stays open. */
class RequireFeature
{
    public function handle(Request $request, Closure $next, string $feature)
    {
        if (! $request->isMethod('get')) {
            $state = app(Features::class)->for($feature, $request->user()->business()->id);
            if (! $state['enabled']) {
                $message = $state['message'] ?? 'Your plan does not include this.';

                return $request->expectsJson() ? response()->json(['message' => $message], 403) : back()->with('error', $message);
            }
        }

        return $next($request);
    }
}
