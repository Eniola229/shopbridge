<?php

namespace App\Http\Controllers\Admin;

use App\Mail\AccountStatusMail;
use App\Mail\PlanChangedMail;
use App\Models\Plan;
use App\Models\Subscription;
use Illuminate\Support\Facades\Mail;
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

        $filter = fn (string $key) => (string) $request->query($key);
        // Businesses this user owns.
        $owned = fn () => DB::table('business_members')->join('businesses', 'businesses.id', '=', 'business_members.business_id')
            ->whereColumn('business_members.user_id', 'users.id')->where('role', 'owner')->whereNull('businesses.deleted_at');
        $users = User::where(fn ($w) => $w->where('name', 'like', $term)->orWhere('email', 'like', $term))
            ->when(in_array($filter('status'), ['active', 'suspended'], true), fn ($q) => $q->where('status', $filter('status')))
            ->when($filter('verified') === 'yes', fn ($q) => $q->whereNotNull('email_verified_at'))
            ->when($filter('verified') === 'no', fn ($q) => $q->whereNull('email_verified_at'))
            ->when($filter('country'), fn ($q, $c) => $q->where('country', $c))
            ->when(strtotime($filter('from')), fn ($q) => $q->whereDate('created_at', '>=', $filter('from')))
            ->when(strtotime($filter('to')), fn ($q) => $q->whereDate('created_at', '<=', $filter('to')))
            ->when($filter('plan'), function ($q, $plan) use ($owned) {
                if ($plan === 'none') {
                    return $q->whereExists($owned()->whereNull('businesses.plan_id'));
                }
                $ids = match ($plan) {
                    'free' => Plan::where('monthly_minor', 0)->pluck('id'),
                    'paid' => Plan::where('monthly_minor', '>', 0)->pluck('id'),
                    default => [$plan],
                };

                return $q->whereExists($owned()->whereIn('businesses.plan_id', $ids));
            })
            ->when($filter('subscription'), fn ($q, $state) => $q->whereExists(DB::table('subscriptions')->whereColumn('subscriptions.user_id', 'users.id')->where('status', $state)))
            ->latest()->paginate(30)->withQueryString();

        return view('admin.customers.index', [
            'users' => $users,
            'plans' => Plan::orderBy('sort')->get(),
            'countries' => User::whereNotNull('country')->distinct()->orderBy('country')->pluck('country'),
        ]);
    }

    public function show(Request $request, User $customer)
    {
        $this->authorize('customers.view');
        $tab = in_array($request->query('tab'), ['subscription', 'businesses', 'activity', 'notes'], true) ? $request->query('tab') : 'profile';

        return view('admin.customers.show', [
            'u' => $customer,
            'tab' => $tab,
            'billing' => $tab === 'subscription' && $request->user('admin')->can('plans.edit') ? $this->billing($customer) : collect(),
            'businesses' => $tab === 'businesses' ? $this->businesses($customer) : collect(),
            'logs' => AuditLog::where(fn ($q) => $q->where('actor_id', $customer->id)->orWhere('subject_id', $customer->id))->latest('created_at')->paginate(20)->withQueryString(),
            'notes' => DB::table('user_notes')->where('user_id', $customer->id)->orderByDesc('created_at')->get(),
        ]);
    }

    /** How much each of this person's businesses holds. Counts and money totals only, never the records. */
    private function businesses(User $customer)
    {
        $rows = DB::table('business_members')->join('businesses', 'businesses.id', '=', 'business_members.business_id')
            ->where('user_id', $customer->id)->whereNull('businesses.deleted_at')->orderBy('businesses.created_at')
            ->get(['businesses.id', 'businesses.name', 'businesses.currency', 'businesses.plan_id', 'business_members.role']);
        $plans = Plan::pluck('name', 'id');

        return $rows->map(function ($b) use ($plans) {
            $of = fn (string $table) => DB::table($table)->where('business_id', $b->id);
            // Cancelled and refunded orders are not money the business made.
            $orders = $of('orders')->selectRaw('currency, status, count(*) as n, sum(total_minor) as total')->groupBy('currency', 'status')->get();
            $value = $orders->whereNotIn('status', ['cancelled', 'refunded']);
            $totals = fn ($set) => $set->groupBy('currency')->map(fn ($g) => (int) $g->sum('total'));

            $b->plan = $plans[$b->plan_id] ?? 'No plan';
            $b->orders = (int) $orders->sum('n');
            $b->order_value = $totals($value);
            $b->paid_value = $totals($value->where('status', '!=', 'pending_payment'));
            $b->order_statuses = $orders->groupBy('status')->map(fn ($g) => (int) $g->sum('n'));
            $b->counts = [
                'Products' => $of('products')->whereNull('deleted_at')->count(),
                'Products live' => $of('products')->whereNull('deleted_at')->where('status', 'active')->count(),
                'Bookable items' => $of('bookable_items')->whereNull('deleted_at')->count(),
                'Bookings' => $of('bookings')->count(),
                'Orders' => $b->orders,
                'Customers' => $of('customers')->count(),
                'Team members' => $of('business_members')->count(),
                'Discount codes' => $of('discounts')->count(),
                'Shipments' => $of('shipments')->count(),
                'Files uploaded' => $of('uploads')->count() + $of('product_files')->whereNull('deleted_at')->count(),
                'Connected services' => $of('connections')->count(),
                'Availability checks' => (int) $of('usage_counters')->where('feature', 'availability_checks')->sum('used'),
            ];
            $b->channels = $of('channel_connections')->where('status', '!=', 'disconnected')->pluck('channel')
                ->map(fn ($k) => \App\Services\Channels\Channels::NAMES[$k] ?? $k)->join(', ');
            $profile = DB::table('businesses')->where('id', $b->id)->value('zernio_profile_id');
            $b->zernio_spend = $profile ? app(\App\Services\Channels\ZernioClient::class)->spend($profile) : null;
            $b->storage = (int) $of('uploads')->sum('size') + (int) $of('product_files')->whereNull('deleted_at')->sum('size');

            return $b;
        });
    }

    /** Plan, subscriptions and invoices for each business this person owns. */
    private function billing(User $customer)
    {
        $owned = DB::table('business_members')->join('businesses', 'businesses.id', '=', 'business_members.business_id')
            ->where('user_id', $customer->id)->where('role', 'owner')->whereNull('businesses.deleted_at')
            ->get(['businesses.id', 'businesses.name', 'businesses.plan_id']);

        return $owned->map(function ($b) {
            $subscriptions = Subscription::with('plan')->where('business_id', $b->id)->latest()->get();

            return (object) [
                'name' => $b->name,
                'plan' => $b->plan_id ? Plan::find($b->plan_id) : null,
                'current' => $subscriptions->first(fn ($s) => in_array($s->status, Subscription::LIVE, true)),
                'subscriptions' => $subscriptions,
                'invoices' => DB::table('billing_invoices')->where('business_id', $b->id)->orderByDesc('paid_at')->get(),
            ];
        });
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
        Mail::to($customer->email)->queue(new AccountStatusMail($customer->name, true, now()->format('j F Y'), $reason));

        return back()->with('status', 'User suspended and signed out.');
    }

    /** Gives a plan without payment to the businesses this person owns. */
    public function plan(Request $request, User $customer)
    {
        $this->authorize('plans.edit');
        $plan = Plan::where('active', true)->findOrFail($request->validate(['plan_id' => ['required', 'uuid']])['plan_id']);
        $owned = DB::table('business_members')->where('user_id', $customer->id)->where('role', 'owner')->pluck('business_id');
        $changed = DB::table('businesses')->whereIn('id', $owned)->where(fn ($q) => $q->whereNull('plan_id')->orWhere('plan_id', '!=', $plan->id))->update(['plan_id' => $plan->id]);
        if (! $changed) {
            return back()->with('status', 'Nothing changed. They are already on this plan or own no business.');
        }
        AuditLogger::log('plan.assigned', $customer, [], ['plan' => $plan->slug]);
        $limits = app(\App\Services\Features::class)->summary($plan->id);
        Mail::to($customer->email)->queue(new PlanChangedMail($customer->name, $plan->name, now()->format('j F Y'), $limits));

        return back()->with('status', 'Plan changed and the user was emailed.');
    }

    public function reactivate(User $customer)
    {
        $this->authorize('customers.suspend');
        if ($customer->status !== 'suspended') {
            return back()->with('status', 'User is already active.');
        }
        $customer->forceFill(['status' => 'active', 'suspended_at' => null, 'suspension_reason' => null])->save();
        AuditLogger::log('user.reactivated', $customer, ['status' => 'suspended'], ['status' => 'active']);
        Mail::to($customer->email)->queue(new AccountStatusMail($customer->name, false, now()->format('j F Y')));

        return back()->with('status', 'User is active again.');
    }
}
