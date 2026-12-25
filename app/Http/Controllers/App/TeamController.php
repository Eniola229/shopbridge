<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Http\Requests\App\InviteMemberRequest;
use App\Http\Requests\App\MemberRoleRequest;
use App\Http\Requests\App\SwitchBusinessRequest;
use App\Mail\TeamInvitationMail;
use App\Models\BusinessInvitation;
use App\Models\BusinessMember;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;

/** The people who work in one business. Everything here is limited to the current business. */
class TeamController extends Controller
{
    public function index(Request $request)
    {
        $business = $request->user()->business();

        return view('app.team', [
            'business' => $business,
            'canManage' => $request->user()->can('manageTeam', $business),
            'members' => BusinessMember::with('user')->where('business_id', $business->id)->orderBy('created_at')->get()->filter->user,
            'invitations' => BusinessInvitation::where('business_id', $business->id)->whereNull('accepted_at')->whereNull('revoked_at')->latest()->get(),
        ]);
    }

    public function invite(InviteMemberRequest $request)
    {
        $business = $request->user()->business();
        $email = strtolower($request->validated('email'));

        if (BusinessMember::where('business_id', $business->id)->whereHas('user', fn ($q) => $q->where('email', $email))->exists()) {
            return back()->withInput()->withErrors(['email' => 'This person is already in your team.']);
        }

        // Seats are shared by all shops on the plan. Each person counts once.
        $pool = \App\Services\PlanLimits::pool($business->id);
        $members = BusinessMember::with('user')->whereIn('business_id', $pool)->get()->filter->user->map(fn ($m) => strtolower($m->user->email))->unique();
        if (! $members->contains($email)) {
            $open = BusinessInvitation::whereIn('business_id', $pool)->whereNull('accepted_at')->whereNull('revoked_at')->where('expires_at', '>', now())->where('email', '!=', $email)
                ->pluck('email')->map(fn ($e) => strtolower($e))->unique()->diff($members)->count();
            app(\App\Services\PlanLimits::class)->ensureRoom('team_members', $members->count() + $open, 'email');
        }

        $this->send($request, $email, $request->validated('role'));

        return back()->with('status', 'Invitation sent to '.$email.'.');
    }

    public function resend(Request $request, BusinessInvitation $invitation)
    {
        $this->owned($request, $invitation);
        $this->send($request, $invitation->email, $invitation->role);

        return back()->with('status', 'A new link was sent. The old one no longer works.');
    }

    public function revoke(Request $request, BusinessInvitation $invitation)
    {
        $this->owned($request, $invitation);
        $invitation->forceFill(['revoked_at' => now()])->save();
        AuditLogger::log('team.invite_revoked', $invitation);

        return back()->with('status', 'Invitation cancelled.');
    }

    public function update(MemberRoleRequest $request, BusinessMember $member)
    {
        abort_unless($member->business_id === $request->user()->business()->id, 404);
        abort_if($member->role === 'owner', 403, 'The owner keeps the Owner role.');

        $before = ['role' => $member->role];
        $member->update(['role' => $request->validated('role')]);
        AuditLogger::log('team.role_changed', $member->user, $before, ['role' => $member->role]);

        return back()->with('status', 'Role changed.');
    }

    /** The owner removes someone, or a member leaves. */
    public function destroy(Request $request, BusinessMember $member)
    {
        $user = $request->user();
        abort_unless($member->business_id === $user->business()->id, 404);
        abort_if($member->role === 'owner', 403, 'The owner cannot be removed.');
        $leaving = $member->user_id === $user->id;
        abort_unless($leaving || $user->can('manageTeam', $user->business()), 403);

        AuditLogger::log($leaving ? 'team.member_left' : 'team.member_removed', $member->user);
        $member->delete();
        $user->forgetBusiness();

        return $leaving
            ? redirect()->route('app.dashboard')->with('status', 'You have left that team.')
            : back()->with('status', 'Removed from the team.');
    }

    public function switch(SwitchBusinessRequest $request)
    {
        $request->user()->switchBusiness($request->validated('business_id'));

        return redirect()->route('app.dashboard')->with('status', 'You are now in '.$request->user()->business()->name.'.');
    }

    private function owned(Request $request, BusinessInvitation $invitation): void
    {
        $business = $request->user()->business();
        abort_unless($invitation->business_id === $business->id, 404);
        $this->authorize('manageTeam', $business);
        abort_if($invitation->accepted_at, 404);
    }

    private function send(Request $request, string $email, string $role): void
    {
        $business = $request->user()->business();
        BusinessInvitation::where('business_id', $business->id)->where('email', $email)->whereNull('accepted_at')->update(['revoked_at' => now()]);
        [$invitation, $plain] = BusinessInvitation::issue($business, $email, $role, $request->user()->id);

        Mail::to($email)->queue(new TeamInvitationMail(
            $business->name,
            BusinessMember::ROLES[$role],
            route('team.invite.show', $plain),
            $invitation->expires_at->format('j M Y, H:i').' UTC',
        ));
        AuditLogger::log('team.invited', $invitation, [], ['role' => $role]);
    }
}
