<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\TwoFactorRequest;
use App\Models\User;
use App\Services\SignIn;
use App\Services\TwoFactor;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Second step for users who turned two-factor on. */
class TwoFactorController extends Controller
{
    public function show(Request $request)
    {
        return $this->pending($request) ? view('auth.two-factor') : redirect()->route('login');
    }

    public function store(TwoFactorRequest $request, TwoFactor $twoFactor, SignIn $signIn)
    {
        $user = $this->pending($request);
        if (! $user) {
            return redirect()->route('login');
        }

        $ok = $request->filled('recovery_code')
            ? $twoFactor->useRecoveryCode($user, $request->recovery_code)
            : $twoFactor->verify($user->two_factor_secret, (string) $request->code);

        if (! $ok) {
            throw ValidationException::withMessages(['code' => 'That code did not work. Wait for a fresh code and try again.']);
        }

        return $signIn->finish($request, $user, (bool) $request->session()->get('user_2fa.remember'));
    }

    /** The person who passed step one in the last 10 minutes. */
    private function pending(Request $request): ?User
    {
        $pending = $request->session()->get('user_2fa');
        if (! $pending || now()->timestamp - $pending['at'] > 600) {
            $request->session()->forget('user_2fa');

            return null;
        }
        $user = User::find($pending['id']);

        return $user && ! $user->isSuspended() && $user->hasTwoFactor() ? $user : null;
    }
}
