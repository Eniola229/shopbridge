<?php

namespace App\Providers;

use App\Models\Admin;
use App\Models\EmailMessage;
use App\Services\BrevoApiTransport;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        config(['mail.mailers.brevo_api' => ['transport' => 'brevo_api']]);
    }

    public function boot(): void
    {
        URL::forceScheme(config('shopbridge.scheme'));
        Mail::extend('brevo_api', fn () => new BrevoApiTransport(config('services.brevo.key')));
        Password::defaults(fn () => Password::min(10)->mixedCase()->numbers());
        Paginator::useBootstrapFive();

        Event::listen(function (MessageSent $event) {
            foreach ($event->message->getTo() as $to) {
                EmailMessage::create([
                    'message_id' => $event->sent->getMessageId(),
                    'recipient' => $to->getAddress(),
                    'subject' => $event->message->getSubject(),
                ]);
            }
        });

        Gate::before(fn ($user) => $user instanceof Admin && $user->isSuper() ? true : null);
        foreach (config('permissions') as $group) {
            foreach (array_keys($group) as $key) {
                Gate::define($key, fn ($user) => $user instanceof Admin && $user->hasPermission($key));
            }
        }

        RateLimiter::for('login', fn (Request $r) => [
            Limit::perMinute(5)->by(strtolower((string) $r->input('email')).'|'.$r->ip()),
            Limit::perMinute(30)->by($r->ip()),
        ]);
        RateLimiter::for('register', fn (Request $r) => Limit::perHour(10)->by($r->ip()));
        RateLimiter::for('password-reset', fn (Request $r) => Limit::perMinute(3)->by($r->ip()));
        RateLimiter::for('two-factor', fn (Request $r) => Limit::perMinute(5)->by((string) $r->session()->get('admin_pending_id', $r->ip())));
    }
}
