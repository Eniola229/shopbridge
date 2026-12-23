<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SuspendUserRequest;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CustomerController extends Controller
{
    public function index(Request $request)
    {
        $this->authorize('customers.view');
        $term = '%'.addcslashes((string) $request->query('q'), '%_\\').'%';

        return view('admin.customers.index', [
            'users' => User::where(fn ($w) => $w->where('name', 'like', $term)->orWhere('email', 'like', $term))->latest()->paginate(30)->withQueryString(),
        ]);
    }

    public function show(Request $request, User $customer)
    {
        $this->authorize('customers.view');
        $tab = in_array($request->query('tab'), ['businesses', 'activity', 'notes'], true) ? $request->query('tab') : 'profile';

        return view('admin.customers.show', [
            'u' => $customer,
            'tab' => $tab,
            'businesses' => DB::table('business_members')->join('businesses', 'businesses.id', '=', 'business_members.business_id')
                ->where('user_id', $customer->id)->whereNull('businesses.deleted_at')->get(['businesses.name', 'businesses.currency', 'business_members.role']),
            'logs' => AuditLog::where(fn ($q) => $q->where('actor_id', $customer->id)->orWhere('subject_id', $customer->id))->latest('created_at')->paginate(20)->withQueryString(),
            'notes' => DB::table('user_notes')->where('user_id', $customer->id)->orderByDesc('created_at')->get(),
        ]);
    }

    public function note(Request $request, User $customer)
    {
        $this->authorize('customers.view');
        $data = $request->validate(['body' => ['required', 'string', 'max:2000']]);
        DB::table('user_notes')->insert(['id' => (string) Str::orderedUuid(), 'user_id' => $customer->id, 'admin_name' => $request->user('admin')->name, 'body' => $data['body'], 'created_at' => now()]);
        AuditLogger::log('user.note_added', $customer);

        return back()->with('status', 'Note added.');
    }

    public function resendVerification(User $customer)
    {
        $this->authorize('customers.suspend');
        if ($customer->hasVerifiedEmail()) {
            return back()->with('error', 'This email is already verified.');
        }
        $customer->sendEmailVerificationNotification();
        AuditLogger::log('user.verification_resent', $customer);

        return back()->with('status', 'Verification email queued.');
    }

    public function impersonate(Request $request, User $customer)
    {
        $this->authorize('customers.impersonate');
        abort_if($customer->isSuspended(), 422, 'Reactivate this user first.');
        $token = Str::random(64);
        Cache::put('impersonate:'.$token, ['user' => $customer->id, 'admin' => $request->user('admin')->email], 60);
        AuditLogger::log('user.impersonated', $customer);

        return redirect()->route('impersonate.start', $token);
    }

    public function suspend(SuspendUserRequest $request, User $customer)
    {
        $this->authorize('customers.suspend');
        $reason = $request->validated('reason');
        $customer->forceFill(['status' => 'suspended', 'suspended_at' => now(), 'suspension_reason' => $reason, 'remember_token' => null])->save();
        DB::table('sessions')->where('user_id', $customer->id)->delete();
        AuditLogger::log('user.suspended', $customer, ['status' => 'active'], ['status' => 'suspended'], $reason);

        return back()->with('status', 'User suspended and signed out.');
    }

    public function reactivate(User $customer)
    {
        $this->authorize('customers.suspend');
        $customer->forceFill(['status' => 'active', 'suspended_at' => null, 'suspension_reason' => null])->save();
        AuditLogger::log('user.reactivated', $customer, ['status' => 'suspended'], ['status' => 'active']);

        return back()->with('status', 'User is active again.');
    }
}
