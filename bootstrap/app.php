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
        $middleware->alias(['admin.access' => AdminAccess::class, 'not.suspended' => EnsureNotSuspended::class]);
        $middleware->append(SecurityHeaders::class);
        $middleware->append(UseAdminSessionCookie::class);
        $middleware->appendToGroup('web', \App\Http\Middleware\ReadOnlyImpersonation::class);
        $middleware->validateCsrfTokens(except: ['webhooks/*']);
        $middleware->redirectGuestsTo(fn ($request) => route($request->routeIs('admin.*') ? 'admin.login' : 'login'));
        $middleware->redirectUsersTo(fn ($request) => route($request->routeIs('admin.*') ? 'admin.dashboard' : 'app.dashboard'));
    })
    ->withExceptions(function (Exceptions $exceptions) {
    })->create();
