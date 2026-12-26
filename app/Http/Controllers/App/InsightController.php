<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Services\Features;
use App\Services\PlanLimits;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Arithmetic on the shop's own paid orders. No AI call, so nothing is invented and nothing costs money. */
class InsightController extends Controller
{
    public function index(Request $request, Features $features)
    {
        $shop = $request->user()->business();
        abort_if($request->user()->businessRole() === 'viewer', 403);
        abort_unless($features->for('insights', PlanLimits::root($shop->id))['enabled'], 403, 'Your plan does not include this.');

        $sold = fn (int $from, int $to) => DB::table('order_items as i')->join('orders as o', 'o.id', '=', 'i.order_id')
            ->where('o.business_id', $shop->id)->whereIn('o.status', ['paid', 'processing', 'ready_for_shipment', 'shipped', 'delivered'])
            ->where('o.created_at', '>=', now()->subDays($from))->where('o.created_at', '<', now()->subDays($to))
            ->groupBy('i.product_id')->selectRaw('i.product_id, SUM(i.quantity) as units')->pluck('units', 'product_id');
        $recent = $sold(30, 0);
        $before = $sold(60, 30);

        $rows = Product::where('status', 'active')->get()->map(function ($p) use ($recent, $before) {
            $now = (int) ($recent[$p->id] ?? 0);
            $then = (int) ($before[$p->id] ?? 0);
            $stock = $p->variants && collect($p->variants)->contains(fn ($v) => ($v['stock'] ?? null) !== null) ? (int) collect($p->variants)->sum('stock') : $p->stock;
            $days = $stock !== null && $now > 0 ? (int) floor($stock / ($now / 30)) : null;
            $tip = match (true) {
                $days !== null && $days < 14 => 'Restock soon: about '.$days.' days of stock left.',
                $now === 0 && $stock !== null && $stock > 0 && $p->created_at->lt(now()->subDays(30)) => 'No sales in 30 days: consider a discount or promotion.',
                $then >= 5 && $now < $then / 2 => 'Sales have more than halved: check price and stock.',
                $now >= 5 && $now > $then * 1.5 => 'Rising: worth featuring.',
                default => null,
            };

            return (object) ['name' => $p->name, 'now' => $now, 'before' => $then, 'tip' => $tip,
                // Weighted toward the latest month; a simple estimate, not a promise.
                'next' => (int) round($now * 0.7 + $then * 0.3)];
        })->filter(fn ($r) => $r->now || $r->before || $r->tip)->sortByDesc('now')->take(100);

        return view('app.insights.index', ['rows' => $rows]);
    }
}
