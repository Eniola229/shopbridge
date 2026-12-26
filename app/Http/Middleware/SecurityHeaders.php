<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        // The chat page is meant to sit in a frame on the merchant's website.
        $framed = $request->routeIs('chat.frame');
        if (! $framed) {
            $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        }
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
        if (config('shopbridge.scheme') === 'https') {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }
        $socket = $request->routeIs('app.inbox.index') && config('channels.realtime.key') ? ' wss://'.config('channels.realtime.ws_host') : '';
        // Script and frame hosts for only the tags that are set up.
        $tags = array_filter([
            config('tracking.meta.pixel_id') ? 'https://connect.facebook.net' : null,
            config('tracking.tiktok.pixel_id') ? 'https://analytics.tiktok.com' : null,
            config('tracking.x.pixel_id') ? 'https://static.ads-twitter.com' : null,
            config('tracking.ga4.measurement_id') || config('tracking.google_ads.id') ? 'https://www.googletagmanager.com' : null,
            config('tracking.google_ads.id') ? 'https://www.googleadservices.com https://googleads.g.doubleclick.net' : null,
        ]);
        $scripts = $tags ? ' '.implode(' ', $tags) : '';
        $frames = config('tracking.google_ads.id') ? "frame-src 'self' https://td.doubleclick.net https://www.googletagmanager.com" : null;
        $response->headers->set('Content-Security-Policy', implode('; ', array_filter([
            "default-src 'self'", "script-src 'self' 'unsafe-inline'".$scripts, $frames, "style-src 'self' 'unsafe-inline'",
            "img-src 'self' data: blob: https:", "media-src 'self' blob: https:", "font-src 'self' data:",
            "connect-src 'self' https:".$socket, 'frame-ancestors '.($framed ? '*' : "'self'"), "base-uri 'self'", "form-action 'self' https://accounts.google.com",
        ])));

        return $response;
    }
}
