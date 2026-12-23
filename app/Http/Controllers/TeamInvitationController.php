<?php

namespace App\Http\Controllers;

use App\Http\Requests\App\AcceptInvitationRequest;
use App\Mail\WelcomeMail;
use App\Models\BusinessInvitation;
use App\Models\BusinessMember;
use App\Models\LegalAcceptance;
use App\Models\User;
use App\Services\AuditLogger;
use App\Support\VisitorCountry;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/** The page behind the link in a team invitation email. */
class TeamInvitationController extends Controller
{
    public function show(Request $request, string $token)
    {
        $invitation = BusinessInvitation::findUsable($token);
        if (! $invitation) {
            return response()->view('auth.team-invite', ['state' => 'invalid', 'invitation' => null, 'token' => $token], 410);
        }

        $user = $request->user('web');
        $state = match (true) {
            $user && $user->email === $invitation->email => 'accept',
            (bool) $user => 'wrong-account',
            User::withTrashed()->where('email', $invitation->email)->exists() => 'log-in',
            default => 'register',
        };
        if ($state === 'log-in') {
            $request->session()->put('url.intended', $request->url()); // come straight back after logging in
        }

        return view('auth.team-invite', ['state' => $state, 'invitation' => $invitation, 'token' => $token]);
    }

    public function accept(AcceptInvitationRequest $request, string $token)
    {
        $invitation = BusinessInvitation::findUsable($token);
        abort_unless($invitation, 410);

        $user = $request->user('web');
        if ($user) {
            abort_unless($user->email === $invitation->email && ! $user->isSuspended(), 403);
        } elseif (User::withTrashed()->where('email', $invitation->email)->exists()) {
            return redirect()->route('team.invite.show', $token);
        }

        $new = ! $user;
        $user = DB::transaction(function () use ($request, $invitation, $user) {
            $locked = BusinessInvitation::whereKey($invitation->id)->lockForUpdate()->first();
            abort_unless($locked->status() === 'pending', 410); // the link works once

            if (! $user) {
                $country = VisitorCountry::fromRequest($request);
                // The link reached this mailbox, so the email is already confirmed.
                $user = User::create([
                    'name' => $request->validated('name'), 'email' => $invitation->email, 'password' => $request->validated('password'),
                    'email_verified_at' => now(), 'country' => $country, 'display_currency' => VisitorCountry::currency($country),
                    'terms_accepted_at' => now(),
                ]);
                LegalAcceptance::record($user, $request->ip());
            } elseif (! $user->email_verified_at) {
                $user->forceFill(['email_verified_at' => now()])->save();
            }

            BusinessMember::updateOrCreate(['business_id' => $invitation->business_id, 'user_id' => $user->id], ['role' => $invitation->role]);
            $user->forceFill(['current_business_id' => $invitation->business_id])->save();
            $locked->forceFill(['accepted_at' => now()])->save();

            return $user;
        });

        if ($new) {
            Auth::guard('web')->login($user);
            $request->session()->regenerate();
            WelcomeMail::sendTo($user);
        }
        $user->forgetBusiness();
        AuditLogger::log('team.invite_accepted', $invitation, [], ['role' => $invitation->role]);

        return redirect()->route('app.dashboard')->with('status', 'You have joined '.$invitation->business->name.'.');
    }
}
