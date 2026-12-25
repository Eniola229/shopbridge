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
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
        if (config('shopbridge.scheme') === 'https') {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }
        // WhatsApp Embedded Signup needs Facebook's script and frame on the channels page only.
        $signup = $request->routeIs('app.channels.index') && config('channels.meta.whatsapp_config_id');
        $socket = $request->routeIs('app.inbox.index') && config('channels.realtime.key') ? ' wss://'.config('channels.realtime.ws_host') : '';
        $response->headers->set('Content-Security-Policy', implode('; ', array_filter([
            "default-src 'self'", "script-src 'self' 'unsafe-inline'".($signup ? ' https://connect.facebook.net' : ''), $signup ? 'frame-src https://www.facebook.com https://web.facebook.com' : null, "style-src 'self' 'unsafe-inline'",
            "img-src 'self' data: blob: https:", "media-src 'self' blob: https:", "font-src 'self' data:",
            "connect-src 'self' https:".$socket, "frame-ancestors 'self'", "base-uri 'self'", "form-action 'self' https://accounts.google.com https://www.facebook.com https://www.instagram.com https://x.com",
        ])));

        return $response;
    }
}
