<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\AdminInvitationMail;
use App\Models\Admin;
use App\Models\AdminInvitation;
use App\Models\Role;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;

class TeamController extends Controller
{
    public function index()
    {
        $this->authorize('admins.view');

        return view('admin.team.index', [
            'admins' => Admin::with('role')->orderBy('name')->get(),
            'invitations' => AdminInvitation::with('role')->whereNull('accepted_at')->latest()->get(),
        ]);
    }

    public function create()
    {
        $this->authorize('admins.invite');

        return view('admin.team.invite', ['roles' => $this->assignableRoles()]);
    }

    public function store(Request $request)
    {
        $this->authorize('admins.invite');

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email:rfc', 'max:190', Rule::unique('admins', 'email')],
            'role_id' => ['required', Rule::in($this->assignableRoles()->pluck('id'))],
        ], ['email.unique' => 'This email already belongs to an admin.']);

        $this->issueInvitation($data['name'], $data['email'], $data['role_id']);

        return redirect()->route('admin.team.index')->with('status', 'Invitation sent. The link works once and expires in '.config('shopbridge.admin.invite_hours').' hours.');
    }

    public function resend(AdminInvitation $invitation)
    {
        $this->authorize('admins.invite');
        abort_if($invitation->accepted_at, 404);
        $this->assertRoleAssignable($invitation->role_id);

        $invitation->forceFill(['revoked_at' => now()])->save();
        $this->issueInvitation($invitation->name, $invitation->email, $invitation->role_id);

        return back()->with('status', 'A fresh invitation was sent. The old link no longer works.');
    }

    public function revoke(AdminInvitation $invitation)
    {
        $this->authorize('admins.invite');
        abort_if($invitation->accepted_at, 404);

        $invitation->forceFill(['revoked_at' => now()])->save();
        AuditLogger::log('admin.invite_revoked', $invitation);

        return back()->with('status', 'Invitation cancelled.');
    }

    public function edit(Admin $admin)
    {
        $this->authorize('roles.manage');
        $this->guardSuper($admin);

        return view('admin.team.edit', ['admin' => $admin->load('role'), 'roles' => $this->assignableRoles()]);
    }

    public function update(Request $request, Admin $admin)
    {
        $this->authorize('roles.manage');
        $this->guardSuper($admin);

        $data = $request->validate(['role_id' => ['required', Rule::in($this->assignableRoles()->pluck('id'))]]);

        DB::transaction(function () use ($admin, $data) {
            $this->lockSupers();

            if ($admin->isSuper() && $data['role_id'] !== $admin->role_id && $this->activeSuperCount() <= 1) {
                abort(422, 'This is the last Super Admin. Make another Super Admin first.');
            }

            $before = ['role' => $admin->role?->slug];
            $admin->update(['role_id' => $data['role_id']]);
            AuditLogger::log('admin.role_changed', $admin, $before, ['role' => Role::find($data['role_id'])->slug]);
        });

        return redirect()->route('admin.team.index')->with('status', 'Role changed.');
    }

    public function suspend(Request $request, Admin $admin)
    {
        $this->authorize('admins.suspend');
        $this->guardSuper($admin);
        abort_if($admin->is($request->user('admin')), 422, 'You cannot suspend your own account.');

        $request->validate(['reason' => ['required', 'string', 'max:500']]);

        DB::transaction(function () use ($admin, $request) {
            $this->lockSupers();

            if ($admin->isSuper() && $this->activeSuperCount() <= 1) {
                abort(422, 'This is the last Super Admin and cannot be suspended.');
            }

            $admin->forceFill(['status' => 'suspended', 'suspended_at' => now(), 'suspension_reason' => $request->reason])->save();
            $this->killSessions($admin);
            AuditLogger::log('admin.suspended', $admin, ['status' => 'active'], ['status' => 'suspended'], $request->reason);
        });

        return back()->with('status', 'Admin suspended and signed out.');
    }

    public function reactivate(Admin $admin)
    {
        $this->authorize('admins.suspend');
        $this->guardSuper($admin);

        $admin->forceFill(['status' => 'active', 'suspended_at' => null, 'suspension_reason' => null, 'failed_attempts' => 0, 'locked_until' => null])->save();
        AuditLogger::log('admin.reactivated', $admin, ['status' => 'suspended'], ['status' => 'active']);

        return back()->with('status', 'Admin is active again.');
    }

    public function forceLogout(Admin $admin)
    {
        $this->authorize('admins.suspend');
        $this->guardSuper($admin);

        $this->killSessions($admin);
        AuditLogger::log('admin.forced_logout', $admin);

        return back()->with('status', 'Signed out everywhere.');
    }

    public function resetTwoFactor(Admin $admin)
    {
        $this->authorize('admins.suspend');
        $this->guardSuper($admin);

        $admin->forceFill(['two_factor_secret' => null, 'two_factor_confirmed_at' => null, 'two_factor_recovery_codes' => null])->save();
        $this->killSessions($admin);
        AuditLogger::log('admin.two_factor_reset', $admin);

        return back()->with('status', 'Two-factor reset. They will set it up again at the next log in.');
    }

    // ----------------------------------------------------------------

    private function issueInvitation(string $name, string $email, string $roleId): void
    {
        $this->assertRoleAssignable($roleId);

        [$invitation, $plain] = AdminInvitation::issue($name, $email, $roleId, auth('admin')->id());

        $link = route('admin.invite.show', $plain);

        Mail::to($invitation->email)->queue(new AdminInvitationMail(
            $invitation->name,
            $invitation->role->name,
            $link,
            $invitation->expires_at->format('j M Y, H:i').' UTC',
        ));

        AuditLogger::log('admin.invited', $invitation, [], ['role' => $invitation->role->slug]);
    }

    /** Only a Super Admin can hand out the Super Admin role. */
    private function assignableRoles()
    {
        $actor = auth('admin')->user();

        return Role::orderBy('name')->get()->reject(fn (Role $r) => $r->isSuper() && ! $actor->isSuper())->values();
    }

    private function assertRoleAssignable(string $roleId): void
    {
        abort_unless($this->assignableRoles()->contains('id', $roleId), 403);
    }

    /** Super Admins can only be changed by other Super Admins. */
    private function guardSuper(Admin $target): void
    {
        abort_if($target->isSuper() && ! auth('admin')->user()->isSuper(), 403, 'Only a Super Admin can change a Super Admin.');
    }

    private function lockSupers(): void
    {
        Admin::whereHas('role', fn ($q) => $q->where('slug', 'super-admin'))->lockForUpdate()->get();
    }

    private function activeSuperCount(): int
    {
        return Admin::where('status', 'active')->whereHas('role', fn ($q) => $q->where('slug', 'super-admin'))->count();
    }

    private function killSessions(Admin $admin): void
    {
        DB::table('sessions')->where('user_id', $admin->id)->delete();
        $admin->forceFill(['remember_token' => null])->save();
    }
}
