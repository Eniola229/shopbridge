<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Coupon;
use App\Models\Plan;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CouponController extends Controller
{
    public function index()
    {
        $this->authorize('coupons.manage');

        return view('admin.coupons.index', ['coupons' => Coupon::latest()->paginate(30), 'plans' => Plan::orderBy('sort')->get()]);
    }

    public function store(Request $request)
    {
        $this->authorize('coupons.manage');
        $request->merge(['code' => strtoupper(trim((string) $request->input('code')))]);
        $data = $request->validate([
            'code' => ['required', 'alpha_dash', 'max:40', 'unique:coupons,code'], 'type' => ['required', Rule::in(['percent', 'fixed'])],
            'value' => ['required', 'numeric', 'min:1', $request->input('type') === 'percent' ? 'max:100' : 'max:100000'],
            'duration' => ['required', Rule::in(['once', 'repeating', 'forever'])], 'periods' => ['nullable', 'required_if:duration,repeating', 'integer', 'min:1', 'max:60'],
            'starts_at' => ['nullable', 'date'], 'ends_at' => ['nullable', 'date', 'after:now'], 'max_redemptions' => ['nullable', 'integer', 'min:1'], 'plan_id' => ['nullable', 'exists:plans,id'],
        ]);
        $data['value'] = (int) round($data['value'] * ($data['type'] === 'fixed' ? 100 : 1));
        $coupon = Coupon::create($data);
        AuditLogger::log('coupon.created', null, [], ['code' => $coupon->code]);

        return back()->with('status', 'Coupon created.');
    }

    public function toggle(Coupon $coupon)
    {
        $this->authorize('coupons.manage');
        $coupon->update(['active' => ! $coupon->active]);
        AuditLogger::log('coupon.toggled', null, [], ['code' => $coupon->code, 'active' => $coupon->active]);

        return back()->with('status', 'Saved.');
    }
}
