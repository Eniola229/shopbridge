<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Business;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function __invoke(Request $request)
    {
        $months = in_array((int) $request->query('months'), [3, 6, 12], true) ? (int) $request->query('months') : 12;
        $money = $request->user('admin')->can('plans.edit');
        // Admin totals span every business, so the tenant scope is removed.
        $all = fn (string $model) => $model::query()->withoutGlobalScope('business');

        $charts = [
            'New users' => $this->monthly($months, fn () => User::query()),
            'New products' => $this->monthly($months, fn () => $all(Product::class)),
            'Orders' => $this->monthly($months, fn () => $all(Order::class)),
            'Bookings' => $this->monthly($months, fn () => $all(Booking::class)),
            'New store customers' => $this->monthly($months, fn () => $all(Customer::class)),
        ];
        $stats = [
            'Users' => User::count(),
            'New in 7 days' => User::where('created_at', '>=', now()->subDays(7))->count(),
            'Businesses' => Business::count(),
            'Products' => $all(Product::class)->count(),
            'Orders' => $all(Order::class)->count(),
            'Bookings' => $all(Booking::class)->count(),
            'Store customers' => $all(Customer::class)->count(),
        ];

        if ($money) {
            // Trials are not revenue yet. A yearly price counts as one twelfth a month.
            $mrr = Subscription::whereIn('status', ['active', 'past_due'])->get(['amount_minor', 'interval'])
                ->sum(fn ($s) => $s->interval === 'year' ? $s->amount_minor / 12 : $s->amount_minor);
            $stats += [
                'MRR' => '$'.number_format($mrr / 100, 2),
                'ARR' => '$'.number_format($mrr * 12 / 100, 2),
                'Paying subscriptions' => Subscription::whereIn('status', ['active', 'past_due'])->where('amount_minor', '>', 0)->count(),
                'Trials' => Subscription::where('status', 'trialing')->count(),
            ];
            $charts['New subscriptions'] = $this->monthly($months, fn () => Subscription::where('status', '!=', 'pending'));
            $charts['Subscription revenue (USD)'] = $this->monthly($months, fn () => DB::table('billing_invoices')->whereNull('refunded_at')->where('currency', 'USD'), 'paid_at', 'amount_minor');
        }

        return view('admin.dashboard', [
            'months' => $months,
            'stats' => $stats,
            'charts' => $charts,
            'orderStatuses' => $all(Order::class)->toBase()->select('status', DB::raw('count(*) as total'))->groupBy('status')->pluck('total', 'status'),
            'recent' => User::latest()->take(8)->get(),
        ]);
    }

    /** One value per calendar month, oldest first: a row count, or a money column summed. */
    private function monthly(int $months, \Closure $query, string $column = 'created_at', ?string $sum = null): array
    {
        $out = [];
        for ($i = $months - 1; $i >= 0; $i--) {
            $start = now()->startOfMonth()->subMonths($i);
            $q = $query()->whereBetween($column, [$start, $start->copy()->endOfMonth()]);
            $out[$start->format('M y')] = $sum ? round($q->sum($sum) / 100, 2) : $q->count();
        }

        return $out;
    }
}
