<?php

use App\Http\Middleware\AdminAccess;
use App\Http\Middleware\EnsureNotSuspended;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\UseAdminSessionCookie;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(web: __DIR__.'/../routes/web.php', commands: __DIR__.'/../routes/console.php', health: '/up')
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->trustProxies(at: '*');
        // Set by the ad and analytics scripts, so they are not encrypted by us.
        $middleware->encryptCookies(except: ['_fbp', '_fbc', '_ttp', '_ga']);
        // Added by email tools after signing; they must not break a signed link.
        \Illuminate\Routing\Middleware\ValidateSignature::except(['utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content']);
        $middleware->alias(['admin.access' => AdminAccess::class, 'not.suspended' => EnsureNotSuspended::class]);
        $middleware->append(SecurityHeaders::class);
        $middleware->append(\App\Http\Middleware\CustomDomain::class);
        $middleware->append(UseAdminSessionCookie::class);
        $middleware->appendToGroup('web', \App\Http\Middleware\ReadOnlyImpersonation::class);
        $middleware->validateCsrfTokens(except: ['webhooks/*', 'unsubscribe/*']);
        $middleware->redirectGuestsTo(fn ($request) => route($request->routeIs('admin.*') ? 'admin.login' : 'login'));
        $middleware->redirectUsersTo(fn ($request) => route($request->routeIs('admin.*') ? 'admin.dashboard' : 'app.dashboard'));
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->render(function (\Illuminate\Routing\Exceptions\InvalidSignatureException $e, $request) {
            if ($request->routeIs('verification.verify')) {
                return redirect()->route('verification.notice')->with('error', 'That confirmation link has expired or is no longer valid. Send yourself a new one below.');
            }
        });
    })->create();
