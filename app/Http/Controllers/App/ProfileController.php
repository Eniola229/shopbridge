<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class ProfileController extends Controller
{
    private const CURRENCIES = ['USD', 'GBP', 'EUR', 'NGN', 'GHS', 'KES', 'ZAR', 'CAD', 'AUD', 'INR', 'AED'];

    public function show(Request $request)
    {
        return view('app.profile', ['user' => $request->user(), 'timezones' => \DateTimeZone::listIdentifiers(), 'currencies' => self::CURRENCIES]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'timezone' => ['required', Rule::in(\DateTimeZone::listIdentifiers())],
            'display_currency' => ['required', Rule::in(self::CURRENCIES)],
            'theme' => ['required', Rule::in(['light', 'dark', 'system'])],
        ]);

        $request->user()->update($data + ['marketing_opt_in' => $request->boolean('marketing_opt_in')]);

        return back()->with('status', 'Your profile is saved.');
    }

    public function password(Request $request)
    {
        $user = $request->user();
        $rules = ['password' => ['required', 'confirmed', Password::defaults()]];
        if ($user->password) {
            $rules['current_password'] = ['required', 'current_password:web'];
        }
        $request->validate($rules);
        $user->update(['password' => $request->password]);
        AuditLogger::log('user.password_changed', $user);

        return back()->with('status', 'Your password is changed.');
    }
}
