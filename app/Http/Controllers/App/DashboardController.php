<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\Product;

class DashboardController extends Controller
{
    public function __invoke()
    {
        return view('app.dashboard', [
            'stats' => [
                'Products' => Product::count(),
                'On sale' => Product::where('status', 'active')->count(),
                'Drafts' => Product::where('status', 'draft')->count(),
                'Low stock' => Product::whereNotNull('low_stock')->whereColumn('stock', '<=', 'low_stock')->count(),
            ],
            'recent' => Product::latest()->take(5)->get(),
        ]);
    }
}
