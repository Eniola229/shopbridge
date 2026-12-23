<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Http\Requests\App\ConfirmPasswordRequest;
use App\Http\Requests\App\DisableTwoFactorRequest;
use App\Http\Requests\App\TwoFactorCodeRequest;
use App\Services\AuditLogger;
use App\Services\TwoFactor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\ValidationException;

/** Optional two-factor for users, managed from the profile page. */
class TwoFactorController extends Controller
{
    private const KEY = 'user_2fa_secret';

    public function __construct(private readonly TwoFactor $twoFactor)
    {
    }

    public function start(ConfirmPasswordRequest $request)
    {
        abort_if($request->user()->hasTwoFactor(), 409);
        $request->session()->put(self::KEY, Crypt::encryptString($this->twoFactor->newSecret()));

        return redirect()->route('app.two-factor.setup');
    }

    public function setup(Request $request)
    {
        $encrypted = $request->session()->get(self::KEY);
        if (! $encrypted) {
            return redirect()->route('app.profile');
        }
        $secret = Crypt::decryptString($encrypted);

        return view('app.two-factor-setup', ['secret' => $secret, 'qr' => $this->twoFactor->qrSvg($request->user()->email, $secret, config('shopbridge.name'))]);
    }

    public function confirm(TwoFactorCodeRequest $request)
    {
        $encrypted = $request->session()->get(self::KEY);
        abort_unless($encrypted, 419);
        $secret = Crypt::decryptString($encrypted);

        if (! $this->twoFactor->verify($secret, $request->validated('code'))) {
            throw ValidationException::withMessages(['code' => 'That code did not match. Check the time on your phone and try the next code.']);
        }

        [$plain, $hashed] = $this->twoFactor->recoveryCodes();
        $user = $request->user();
        $user->forceFill(['two_factor_secret' => $secret, 'two_factor_confirmed_at' => now(), 'two_factor_recovery_codes' => $hashed])->save();
        $request->session()->forget(self::KEY);
        AuditLogger::log('user.two_factor_enabled', $user);

        return redirect()->route('app.two-factor.codes')->with('recovery_codes', $plain);
    }

    public function codes(Request $request)
    {
        $codes = $request->session()->get('recovery_codes');

        return $codes ? view('app.two-factor-codes', ['codes' => $codes]) : redirect()->route('app.profile');
    }

    public function destroy(DisableTwoFactorRequest $request)
    {
        $user = $request->user();
        if (! $user->password && ! $this->twoFactor->verify((string) $user->two_factor_secret, (string) $request->validated('code'))) {
            throw ValidationException::withMessages(['code' => 'That code did not work.']);
        }
        $user->forceFill(['two_factor_secret' => null, 'two_factor_confirmed_at' => null, 'two_factor_recovery_codes' => null])->save();
        AuditLogger::log('user.two_factor_disabled', $user);

        return redirect()->route('app.profile')->with('status', 'Two-factor is off.');
    }
}
