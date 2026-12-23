<?php

namespace App\Services;

use App\Models\User;
use App\Support\VisitorCountry;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** One way in for every method (password, Google), so two-factor can never be skipped. */
class SignIn
{
    public function start(Request $request, User $user, bool $remember = false)
    {
        if ($user->hasTwoFactor()) {
            $request->session()->regenerate();
            $request->session()->put('user_2fa', ['id' => $user->id, 'remember' => $remember, 'at' => now()->timestamp]);

            return redirect()->route('two-factor.challenge');
        }

        return $this->finish($request, $user, $remember);
    }

    public function finish(Request $request, User $user, bool $remember)
    {
        Auth::guard('web')->login($user, $remember);
        $request->session()->forget('user_2fa');
        $request->session()->regenerate();

        $fields = ['last_login_at' => now(), 'last_login_ip' => $request->ip()];
        if (! $user->country && ($country = VisitorCountry::fromRequest($request))) {
            $fields['country'] = $country;
        }
        $user->forceFill($fields)->save();

        return redirect()->intended(route('app.dashboard'));
    }
}
