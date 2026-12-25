<?php

namespace App\Providers;

use App\Models\Admin;
use App\Mail\WelcomeMail;
use App\Models\EmailMessage;
use App\Models\User;
use App\Services\BrevoApiTransport;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Auth\Events\Verified;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\DB;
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
        $this->app->bind(\App\Contracts\AiProvider::class, \App\Services\Ai\AiRouter::class);
        config(['mail.mailers.brevo_api' => ['transport' => 'brevo_api']]);
    }

    public function boot(): void
    {
        // Online, and in queue workers and commands, build links from APP_URL so email signatures stay valid.
        // On your own computer, pages follow the address in the browser, so CSS and JS load on any host or port.
        if ($this->app->runningInConsole() || ! $this->app->environment('local')) {
            $root = rtrim((string) config('app.url'), '/');
            // APP_URL typed without http:// or https:// would otherwise produce broken links.
            if (! parse_url($root, PHP_URL_SCHEME)) {
                $root = config('shopbridge.scheme').'://'.$root;
            }
            URL::forceRootUrl($root);
            URL::forceScheme(parse_url($root, PHP_URL_SCHEME) ?: config('shopbridge.scheme'));
        }
        Mail::extend('brevo_api', fn () => new BrevoApiTransport(config('services.brevo.key')));
        Password::defaults(fn () => Password::min(10)->mixedCase()->numbers());
        Paginator::useBootstrapFive();
        // A support agent's reply raises a notice, at most one an hour.
        \App\Models\SupportMessage::created(fn ($m) => rescue(function () use ($m) {
            $user = $m->sender === 'agent' && ! $m->internal ? User::find(DB::table('support_tickets')->where('id', $m->ticket_id)->value('user_id')) : null;
            if ($user && ! DB::table('app_notifications')->where('user_id', $user->id)->where('type', 'support')->where('created_at', '>=', now()->subHour())->exists()
                && ($t = DB::table('notification_templates')->where('key', 'support')->where('enabled', true)->first())) {
                app(\App\Services\Notify\Notifier::class)->send($user, 'support', $t->title, $t->body, route('app.dashboard', [], false));
            }
        }));
        \App\Models\Order::observe(\App\Observers\OrderGrowthObserver::class);

        Event::listen(fn (Verified $event) => $event->user instanceof User ? WelcomeMail::sendTo($event->user) : null);

        // Never send to an address that bounced or reported us: it damages delivery for everyone.
        Event::listen(function (MessageSending $event) {
            foreach ($event->message->getTo() as $to) {
                $address = strtolower($to->getAddress());
                if (DB::table('suppressions')->where('email', $address)->whereIn('reason', ['hard_bounce', 'spam', 'complaint', 'blocked'])->exists()) {
                    EmailMessage::create(['recipient' => $address, 'subject' => $event->message->getSubject(), 'status' => 'suppressed']);

                    return false;
                }
            }
        });

        // Admin > Notifications and email: a changed subject or an added note for a kind of email.
        Event::listen(function (MessageSending $event) {
            $class = $event->data['__laravel_mailable'] ?? null;
            $t = $class ? rescue(fn () => DB::table('email_templates')->where('key', class_basename($class))->first(), null, false) : null;
            if ($t?->subject) {
                $event->message->subject($t->subject);
            }
            if ($t?->note && ($html = $event->message->getHtmlBody())) {
                $note = '<p style="max-width:560px;margin:0 auto;padding:12px 16px;font-family:Arial,sans-serif;font-size:14px">'.nl2br(e($t->note)).'</p>';
                $event->message->html(str_contains($html, '</body>') ? str_replace('</body>', $note.'</body>', $html) : $html.$note);
            }
        });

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
        RateLimiter::for('user-two-factor', fn (Request $r) => Limit::perMinute(5)->by((string) $r->session()->get('user_2fa.id', $r->ip())));
        RateLimiter::for('two-factor', fn (Request $r) => Limit::perMinute(5)->by((string) $r->session()->get('admin_pending_id', $r->ip())));
    }
}
