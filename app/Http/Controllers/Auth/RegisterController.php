<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterRequest;
use App\Models\LegalAcceptance;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Tracking\Tracking;
use App\Support\Consent;
use App\Support\VisitorCountry;
use Illuminate\Auth\Events\Registered;
use Illuminate\Support\Facades\Auth;

class RegisterController extends Controller
{
    public function create()
    {
        return view('auth.register');
    }

    public function store(RegisterRequest $request)
    {
        $data = $request->validated();

        $country = VisitorCountry::fromRequest($request);

        $user = User::create([
            'name' => $data['name'],
            'email' => strtolower($data['email']),
            'password' => $data['password'],
            'country' => $country,
            'display_currency' => VisitorCountry::currency($country),
            'terms_accepted_at' => now(),
            'last_login_at' => now(),
            'last_login_ip' => $request->ip(),
        ]);

        $user->forceFill(['plan_required' => true, 'tracking_consent' => Consent::marketing($request)])->save();
        LegalAcceptance::record($user, $request->ip());
        event(new Registered($user));
        AuditLogger::log('user.registered', $user);

        Auth::guard('web')->login($user);
        $request->session()->regenerate();
        Tracking::event('registration', $user, [], 'signup-'.$user->id);

        return redirect()->route('verification.notice');
    }
}
