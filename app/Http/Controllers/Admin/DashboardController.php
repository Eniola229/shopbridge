<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\Product;
use App\Models\User;

class DashboardController extends Controller
{
    public function __invoke()
    {
        return view('admin.dashboard', [
            'stats' => [
                'Users' => User::count(),
                'New in 7 days' => User::where('created_at', '>=', now()->subDays(7))->count(),
                'Businesses' => Business::count(),
                'Products' => Product::withoutGlobalScope('business')->count(),
            ],
            'recent' => User::latest()->take(8)->get(),
        ]);
    }
}
