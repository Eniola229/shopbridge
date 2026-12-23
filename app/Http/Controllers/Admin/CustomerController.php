<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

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

    public function suspend(Request $request, User $customer)
    {
        $this->authorize('customers.suspend');
        $reason = $request->validate(['reason' => ['required', 'string', 'max:500']])['reason'];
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
