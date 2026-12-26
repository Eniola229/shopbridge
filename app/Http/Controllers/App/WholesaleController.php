<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Product;
use App\Services\AuditLogger;
use Illuminate\Http\Request;

class WholesaleController extends Controller
{
    public function index(Request $request)
    {
        abort_unless($request->user()->canManageProducts(), 403);
        $term = '%'.addcslashes((string) $request->query('q'), '%_\\').'%';

        return view('app.wholesale.index', [
            'products' => Product::where('type', '!=', 'bundle')->where('name', 'like', $term)->orderBy('name')->paginate(20)->withQueryString(),
            'buyers' => Customer::where('wholesale', true)->orderBy('name')->limit(200)->get(),
        ]);
    }

    public function product(Request $request, Product $product)
    {
        abort_unless($request->user()->canManageProducts() && $product->type !== 'bundle', 403);
        $data = $request->validate(['price' => 'nullable|numeric|min:0.01|max:100000000', 'min_qty' => 'nullable|required_with:price|integer|min:2|max:100000']);
        $on = ($data['price'] ?? null) !== null;
        $product->forceFill([
            'wholesale_price_minor' => $on ? (int) round($data['price'] * 100) : null,
            'wholesale_min_qty' => $on ? (int) $data['min_qty'] : null,
            'wholesale_approved_only' => $on && $request->boolean('approved_only'),
        ])->save();
        AuditLogger::log('product.wholesale', $product);

        return back()->with('success', 'Saved.');
    }

    public function approve(Request $request)
    {
        abort_unless($request->user()->canManageProducts(), 403);
        $data = $request->validate(['email' => 'required|email|max:190']);
        $customer = Customer::where('email', $data['email'])->first();
        if (! $customer) {
            return back()->with('error', 'No customer has that email. Add them under Customers first.');
        }
        $customer->forceFill(['wholesale' => true])->save();
        AuditLogger::log('customer.wholesale_approved', $customer);

        return back()->with('success', $customer->name.' can now get approved-only prices.');
    }

    public function remove(Request $request, Customer $customer)
    {
        abort_unless($request->user()->canManageProducts(), 403);
        $customer->forceFill(['wholesale' => false])->save();
        AuditLogger::log('customer.wholesale_removed', $customer);

        return back()->with('success', 'Removed.');
    }
}
