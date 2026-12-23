<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditLogger;
use App\Support\VisitorCountry;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;

class RegisterController extends Controller
{
    public function create()
    {
        return view('auth.register');
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email:rfc', 'max:190', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::defaults()],
            'terms' => ['accepted'],
        ], [
            'terms.accepted' => 'Please tick the box to accept the Terms and the Privacy Policy.',
            'email.unique' => 'An account with this email already exists. Try logging in instead.',
        ]);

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


        event(new Registered($user));
        AuditLogger::log('user.registered', $user);

        Auth::guard('web')->login($user);
        $request->session()->regenerate();

        return redirect()->route('verification.notice');
    }
}
