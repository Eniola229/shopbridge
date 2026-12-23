<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\User;
use App\Services\SignIn;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class LoginController extends Controller
{
    public function create()
    {
        return view('auth.login');
    }

    public function store(LoginRequest $request, SignIn $signIn)
    {
        $credentials = $request->validated();

        $user = User::where('email', strtolower($credentials['email']))->first();

        // Same message for "no such account" and "wrong password".
        $ok = $user && $user->password && Hash::check($credentials['password'], $user->password);

        if (! $ok) {
            throw ValidationException::withMessages(['email' => 'These details do not match an account. Check them and try again.']);
        }

        if ($user->isSuspended()) {
            throw ValidationException::withMessages([
                'email' => 'This account is suspended. Reason: '.($user->suspension_reason ?: 'not given').'. Contact support if you think this is a mistake.',
            ]);
        }

        return $signIn->start($request, $user, $request->boolean('remember'));
    }

    public function destroy(Request $request)
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('status', 'You have been logged out.');
    }
}
