<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\Discount;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** An affiliate is a person tied to a discount code. Commission is worked out from paid orders that used it. */
class AffiliateController extends Controller
{
    public function index(Request $request)
    {
        abort_if($request->user()->businessRole() === 'viewer', 403);
        $shop = $request->user()->business();
        $rows = DB::table('affiliates')->where('business_id', $shop->id)->orderBy('name')->get()->map(function ($a) use ($shop) {
            // Goods only: delivery and tax earn nothing. Refunded and cancelled orders drop out.
            $sales = DB::table('orders')->where(['business_id' => $shop->id, 'discount_code' => $a->code])
                ->where(fn ($q) => $q->where('currency', $shop->currency)->orWhereNotNull('fx_rate'))
                ->whereIn('status', ['paid', 'processing', 'ready_for_shipment', 'shipped', 'delivered'])
                ->where('created_at', '>=', $a->created_at)
                ->get(['total_minor', 'shipping_minor', 'tax_minor', 'fx_rate']);
            $a->orders = $sales->count();
            $a->sales = $sales->sum(fn ($o) => (int) round(max(0, $o->total_minor - $o->shipping_minor - $o->tax_minor) / ($o->fx_rate ?: 1)));
            $a->owed = (int) floor($a->sales * $a->percent / 100) - $a->paid_minor;

            return $a;
        });

        return view('app.affiliates.index', ['affiliates' => $rows, 'codes' => Discount::orderBy('code')->pluck('code'), 'currency' => $shop->currency]);
    }

    public function store(Request $request)
    {
        abort_if($request->user()->businessRole() === 'viewer', 403);
        $id = $request->user()->business()->id;
        $data = $request->validate([
            'name' => 'required|string|max:190',
            'code' => ['required', Rule::exists('discounts', 'code')->where('business_id', $id), Rule::unique('affiliates', 'code')->where('business_id', $id)],
            'percent' => 'required|integer|min:1|max:90',
        ]);
        DB::table('affiliates')->insert($data + ['id' => (string) Str::orderedUuid(), 'business_id' => $id, 'created_at' => now(), 'updated_at' => now()]);

        return back()->with('success', 'Affiliate added.');
    }

    /** Records money the owner has paid outside Shopbridge. Nothing is sent from here. */
    public function paid(Request $request, string $affiliate)
    {
        abort_if($request->user()->businessRole() === 'viewer', 403);
        $data = $request->validate(['amount' => 'required|numeric|min:0.01|max:100000000']);
        $done = DB::table('affiliates')->where(['id' => $affiliate, 'business_id' => $request->user()->business()->id])
            ->increment('paid_minor', (int) round($data['amount'] * 100), ['updated_at' => now()]);
        abort_unless($done, 404);

        return back()->with('success', 'Payout recorded.');
    }
}
