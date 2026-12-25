<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Models\Subscription;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SubscriptionController extends Controller
{
    public const STATUSES = ['trialing', 'active', 'past_due', 'unpaid', 'paused', 'canceled', 'refunded', 'pending'];

    public function index(Request $request)
    {
        $this->authorize('plans.edit');
        $status = (string) $request->query('status');
        $term = '%'.addcslashes((string) $request->query('q'), '%_\\').'%';

        return view('admin.subscriptions.index', [
            // Unfinished checkouts are hidden unless asked for.
            'subscriptions' => $this->query()
                ->when(in_array($status, self::STATUSES, true), fn ($q) => $q->where('subscriptions.status', $status), fn ($q) => $q->where('subscriptions.status', '!=', 'pending'))
                ->when($request->query('plan'), fn ($q, $plan) => $q->where('plan_id', $plan))
                ->where(fn ($q) => $q->where('users.name', 'like', $term)->orWhere('users.email', 'like', $term)->orWhere('businesses.name', 'like', $term))
                ->latest('subscriptions.created_at')->paginate(30)->withQueryString(),
            'counts' => Subscription::select('status', DB::raw('count(*) as total'))->groupBy('status')->pluck('total', 'status'),
            'plans' => Plan::orderBy('sort')->get(),
            'statuses' => self::STATUSES,
        ]);
    }

    public function show(string $subscription)
    {
        $this->authorize('plans.edit');
        $sub = $this->query()->where('subscriptions.id', $subscription)->firstOrFail();

        return view('admin.subscriptions.show', [
            'sub' => $sub,
            'invoices' => DB::table('billing_invoices')->where('subscription_id', $sub->id)->orderByDesc('paid_at')->get(),
        ]);
    }

    private function query()
    {
        return Subscription::with('plan')
            ->leftJoin('users', 'users.id', '=', 'subscriptions.user_id')
            ->leftJoin('businesses', 'businesses.id', '=', 'subscriptions.business_id')
            ->select('subscriptions.*', 'users.name as user_name', 'users.email as user_email', 'businesses.name as business_name');
    }
}
