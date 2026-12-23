<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Services\AuditLogger;
use App\Services\TwoFactor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;

/**
 * Admin sign-in has two steps. Step 1 checks the password and only remembers
 * "this admin passed the password" in the session. The admin guard is signed in
 * only after the 2FA code is correct (step 2).
 */
class AuthController extends Controller
{
    public function __construct(private readonly TwoFactor $twoFactor)
    {
    }

    public function create()
    {
        return view('admin.auth.login');
    }

    public function store(Request $request)
    {
        $data = $request->validate(['email' => ['required', 'email'], 'password' => ['required', 'string']]);
        $generic = 'These details do not match an admin account.';

        $admin = Admin::with('role')->where('email', strtolower($data['email']))->first();

        if (! $admin) {
            Hash::check($data['password'], '$2y$10$kCgb32TRE1t5UjKPrQghauudUiHuz59CUjTHIfBdgtPnTtnEB7Fq2'); // keeps timing similar
            throw ValidationException::withMessages(['email' => $generic]);
        }

        if ($admin->isLocked()) {
            $minutes = max(1, (int) ceil(now()->diffInMinutes($admin->locked_until, false)));
            throw ValidationException::withMessages(['email' => "Too many wrong attempts. Try again in {$minutes} minutes."]);
        }

        if (! Hash::check($data['password'], $admin->password)) {
            $this->recordFailure($admin);
            throw ValidationException::withMessages(['email' => $generic]);
        }

        if ($admin->isSuspended()) {
            throw ValidationException::withMessages(['email' => 'This admin account is suspended. Ask a Super Admin for help.']);
        }

        $request->session()->regenerate();
        $request->session()->put([
            'admin_pending_id' => $admin->id,
            'admin_pending_at' => now()->timestamp,
        ]);

        return redirect()->route($admin->hasTwoFactor() ? 'admin.2fa.challenge' : 'admin.2fa.setup');
    }

    public function challenge(Request $request)
    {
        $this->pending($request) ?: abort(redirect()->route('admin.login'));

        return view('admin.auth.challenge');
    }

    public function verify(Request $request)
    {
        $admin = $this->pending($request) ?: abort(redirect()->route('admin.login'));

        $request->validate(['code' => ['nullable', 'string', 'max:20'], 'recovery_code' => ['nullable', 'string', 'max:30']]);

        $ok = false;

        if ($request->filled('recovery_code')) {
            $ok = $this->twoFactor->useRecoveryCode($admin, $request->recovery_code);
        } elseif ($request->filled('code')) {
            $ok = $this->twoFactor->verify($admin->two_factor_secret, $request->code);
        }

        if (! $ok) {
            $this->recordFailure($admin);
            throw ValidationException::withMessages(['code' => 'That code did not work. Wait for a fresh code from your app and try again.']);
        }

        return $this->finish($request, $admin);
    }

    public function setup(Request $request)
    {
        $admin = $this->pending($request) ?: abort(redirect()->route('admin.login'));

        if ($admin->hasTwoFactor()) {
            return redirect()->route('admin.2fa.challenge');
        }

        if (! $request->session()->has('admin_2fa_secret')) {
            $request->session()->put('admin_2fa_secret', Crypt::encryptString($this->twoFactor->newSecret()));
        }

        $secret = Crypt::decryptString($request->session()->get('admin_2fa_secret'));

        return view('admin.auth.setup', ['qr' => $this->twoFactor->qrSvg($admin, $secret), 'secret' => $secret]);
    }

    public function confirmSetup(Request $request)
    {
        $admin = $this->pending($request) ?: abort(redirect()->route('admin.login'));
        $request->validate(['code' => ['required', 'string', 'max:20']]);

        $encrypted = $request->session()->get('admin_2fa_secret');
        abort_unless($encrypted, 419);
        $secret = Crypt::decryptString($encrypted);

        if (! $this->twoFactor->verify($secret, $request->code)) {
            throw ValidationException::withMessages(['code' => 'That code did not match. Check the time on your phone and try the next code.']);
        }

        [$plain, $hashed] = $this->twoFactor->recoveryCodes();

        $admin->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_confirmed_at' => now(),
            'two_factor_recovery_codes' => $hashed,
        ])->save();

        $request->session()->forget('admin_2fa_secret');
        AuditLogger::log('admin.two_factor_enabled', $admin);

        $response = $this->finish($request, $admin, route('admin.2fa.recovery'));
        $request->session()->flash('recovery_codes', $plain);

        return $response;
    }

    public function recovery(Request $request)
    {
        $codes = $request->session()->get('recovery_codes');

        return $codes ? view('admin.auth.recovery', ['codes' => $codes]) : redirect()->route('admin.dashboard');
    }

    public function destroy(Request $request)
    {
        Auth::guard('admin')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('admin.login');
    }

    public function forgot()
    {
        return view('admin.auth.forgot-password');
    }

    public function sendReset(Request $request)
    {
        $request->validate(['email' => ['required', 'email']]);
        Password::broker('admins')->sendResetLink(['email' => strtolower($request->email)]);

        return back()->with('status', 'If an admin account exists for that email, we sent a reset link.');
    }

    public function resetForm(Request $request, string $token)
    {
        return view('admin.auth.reset-password', ['token' => $token, 'email' => $request->query('email')]);
    }

    public function reset(Request $request)
    {
        $request->validate([
            'token' => ['required'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', PasswordRule::defaults()],
        ]);

        $status = Password::broker('admins')->reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (Admin $admin, string $password) {
                $admin->forceFill(['password' => $password, 'remember_token' => Str::random(60), 'failed_attempts' => 0, 'locked_until' => null])->save();
                AuditLogger::log('admin.password_reset', $admin);
            }
        );

        return $status === Password::PASSWORD_RESET
            ? redirect()->route('admin.login')->with('status', 'Password changed. Log in with your new password.')
            : back()->withInput($request->only('email'))->withErrors(['email' => 'This reset link is not valid any more. Ask for a new one.']);
    }

    // ----------------------------------------------------------------

    private function pending(Request $request): ?Admin
    {
        $id = $request->session()->get('admin_pending_id');
        $at = (int) $request->session()->get('admin_pending_at', 0);

        if (! $id || now()->timestamp - $at > 600) { // password step must be finished within 10 minutes
            $request->session()->forget(['admin_pending_id', 'admin_pending_at']);

            return null;
        }

        $admin = Admin::with('role')->find($id);

        return $admin && ! $admin->isSuspended() && ! $admin->isLocked() ? $admin : null;
    }

    private function recordFailure(Admin $admin): void
    {
        $attempts = $admin->failed_attempts + 1;

        if ($attempts >= config('shopbridge.admin.max_failed_logins')) {
            $admin->forceFill(['failed_attempts' => 0, 'locked_until' => now()->addMinutes(config('shopbridge.admin.lockout_minutes'))])->save();
            AuditLogger::log('admin.locked_out', $admin, [], [], 'Too many wrong passwords or codes');
        } else {
            $admin->forceFill(['failed_attempts' => $attempts])->save();
        }
    }

    private function finish(Request $request, Admin $admin, ?string $to = null)
    {
        Auth::guard('admin')->login($admin);
        $request->session()->forget(['admin_pending_id', 'admin_pending_at']);
        $request->session()->regenerate();

        $admin->forceFill([
            'failed_attempts' => 0,
            'locked_until' => null,
            'last_login_at' => now(),
            'last_login_ip' => $request->ip(),
        ])->save();

        AuditLogger::log('admin.login', $admin);

        return $to ? redirect()->to($to) : redirect()->intended(route('admin.dashboard'));
    }
}
