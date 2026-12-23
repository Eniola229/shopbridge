<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Admin;
use App\Models\AdminInvitation;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;

class InvitationController extends Controller
{
    public function show(string $token)
    {
        $invitation = AdminInvitation::findUsable($token);

        return $invitation
            ? view('admin.auth.invite', ['invitation' => $invitation, 'token' => $token])
            : response()->view('admin.auth.invite-invalid', [], 410);
    }

    public function accept(Request $request, string $token)
    {
        $invitation = AdminInvitation::findUsable($token);
        abort_unless($invitation, 410);

        $request->validate(['password' => ['required', 'confirmed', Password::defaults()]]);

        if (Admin::where('email', $invitation->email)->exists()) {
            return redirect()->route('admin.login')->withErrors(['email' => 'An admin with this email already exists. Log in instead.']);
        }

        $admin = Admin::create([
            'name' => $invitation->name,
            'email' => $invitation->email,
            'password' => $request->password,
            'role_id' => $invitation->role_id,
            'status' => 'active',
        ]);

        $invitation->forceFill(['accepted_at' => now()])->save();
        AuditLogger::log('admin.invite_accepted', $admin, [], ['role_id' => $invitation->role_id]);

        // Straight on to 2FA setup: the account is not usable without it.
        $request->session()->regenerate();
        $request->session()->put(['admin_pending_id' => $admin->id, 'admin_pending_at' => now()->timestamp]);

        return redirect()->route('admin.2fa.setup');
    }
}
