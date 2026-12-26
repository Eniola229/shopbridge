<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Mail\WelcomeMail;
use App\Models\LegalAcceptance;
use App\Models\User;
use App\Services\SignIn;
use App\Services\AuditLogger;
use App\Services\Tracking\Tracking;
use App\Support\Consent;
use App\Support\VisitorCountry;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;

class GoogleController extends Controller
{
    public function redirect()
    {
        abort_unless(config('services.google.client_id'), 404);

        return Socialite::driver('google')->redirect();
    }

    public function callback(Request $request)
    {
        try {
            $google = Socialite::driver('google')->user();
        } catch (\Throwable $e) {
            report($e);

            return redirect()->route('login')->withErrors(['email' => 'Google sign-in did not finish. Please try again.']);
        }

        $email = strtolower((string) $google->getEmail());
        $verifiedByGoogle = (bool) ($google->user['email_verified'] ?? $google->user['verified_email'] ?? false);

        if ($email === '' || ! $verifiedByGoogle) {
            return redirect()->route('login')->withErrors(['email' => 'Google did not confirm this email address, so we cannot sign you in with it.']);
        }

        $user = User::where('google_id', $google->getId())->first();

        if (! $user) {
            $user = User::where('email', $email)->first();

            if ($user) {
                // An account with this email already exists: link it. Google confirmed the address.
                if (! $user->email_verified_at) {
                    $user->forceFill(['password' => null, 'remember_token' => null]);
                }
                $wasUnverified = ! $user->email_verified_at;
                $user->forceFill([
                    'google_id' => $google->getId(),
                    'email_verified_at' => $user->email_verified_at ?? now(),
                ])->save();
                AuditLogger::log('user.google_linked', $user);
                if ($wasUnverified) {
                    WelcomeMail::sendTo($user);
                }
            } else {
                $country = VisitorCountry::fromRequest($request);
                $user = User::create([
                    'name' => $google->getName() ?: Str::before($email, '@'),
                    'email' => $email,
                    'google_id' => $google->getId(),
                    'email_verified_at' => now(),
                    'country' => $country,
                    'display_currency' => VisitorCountry::currency($country),
                    'terms_accepted_at' => now(),
                ]);
                $user->forceFill(['plan_required' => true, 'tracking_consent' => Consent::marketing($request)])->save();
                LegalAcceptance::record($user, $request->ip());
                AuditLogger::log('user.registered', $user, [], ['method' => 'google']);
                WelcomeMail::sendTo($user);
                Tracking::event('registration', $user, [], 'signup-'.$user->id);
            }
        }

        if ($user->isSuspended()) {
            return redirect()->route('login')->withErrors([
                'email' => 'This account is suspended. Reason: '.($user->suspension_reason ?: 'not given').'.',
            ]);
        }

        return app(SignIn::class)->start($request, $user, true);
    }
}
