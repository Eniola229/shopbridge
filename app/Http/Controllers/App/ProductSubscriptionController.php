<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ProductSubscriptionController extends Controller
{
    public function index(Request $request)
    {
        abort_unless($request->user()->canManageProducts(), 403);
        $shop = $request->user()->business();

        return view('app.subscriptions.index', [
            'products' => Product::where('type', '!=', 'bundle')->orderBy('name')->paginate(20, ['*'], 'products'),
            'subs' => DB::table('product_subscriptions as s')->join('customers as c', 'c.id', '=', 's.customer_id')->join('products as p', 'p.id', '=', 's.product_id')
                ->where('s.business_id', $shop->id)->where('s.status', '!=', 'pending')->orderByDesc('s.created_at')
                ->select('s.*', 'c.name as customer', 'p.name as product')->paginate(20, ['*'], 'subs'),
        ]);
    }

    public function product(Request $request, Product $product)
    {
        abort_unless($request->user()->canManageProducts() && $product->type !== 'bundle', 403);
        $data = $request->validate(['every' => 'nullable|in:week,month']);
        $product->forceFill(['subscribe_every' => $data['every'] ?? null])->save();

        return back()->with('success', 'Saved.');
    }

    /** Always allowed, even when the plan no longer includes subscriptions. */
    public function cancel(Request $request, string $subscription)
    {
        abort_unless($request->user()->canManageProducts(), 403);
        abort_unless(DB::table('product_subscriptions')->where(['id' => $subscription, 'business_id' => $request->user()->business()->id])
            ->update(['status' => 'cancelled', 'updated_at' => now()]), 404);

        return back()->with('success', 'Subscription cancelled.');
    }
}
