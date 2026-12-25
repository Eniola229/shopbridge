<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;

class DashboardController extends Controller
{
    public function __invoke()
    {
        // First visit after choosing a plan: open the guided setup once. It records itself on view.
        if (request()->user()->isBusinessOwner() && ! request()->user()->business()->setup_state) {
            return redirect()->route('app.setup');
        }
        return view('app.dashboard', [
            'stats' => [
                'Products' => Product::count(),
                'On sale' => Product::where('status', 'active')->count(),
                'Drafts' => Product::where('status', 'draft')->count(),
                'Low stock' => count(Product::lowStockIds()),
                'Orders' => Order::count(),
                'Awaiting payment' => Order::where('status', 'pending_payment')->count(),
                'Orders to send' => Order::whereIn('status', ['paid', 'processing', 'ready_for_shipment'])->count(),
                'Customers' => Customer::count(),
            ],
            'recent' => Product::latest()->take(5)->get(),
        ]);
    }
}
