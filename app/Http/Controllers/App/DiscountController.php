<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\Discount;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class DiscountController extends Controller
{
    public function index(Request $request)
    {
        return view('app.discounts.index', ['discounts' => Discount::latest()->paginate(20), 'currency' => $request->user()->business()->currency]);
    }

    public function store(Request $request)
    {
        abort_unless($request->user()->canManageProducts(), 403);
        $request->merge(['code' => Str::upper(trim((string) $request->input('code')))]);
        $data = $request->validate([
            'code' => ['required', 'alpha_dash', 'max:40', Rule::unique('discounts')->where('business_id', $request->user()->business()->id)],
            'type' => ['required', 'in:percent,fixed,shipping'],
            'value' => ['exclude_if:type,shipping', 'required', 'numeric', 'gt:0', $request->input('type') === 'percent' ? 'max:100' : 'max:100000000', $request->input('type') === 'percent' ? 'integer' : 'decimal:0,2'],
            'minimum' => ['nullable', 'numeric', 'min:0', 'max:100000000'], 'max_uses' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'starts_on' => ['nullable', 'date'], 'ends_on' => ['nullable', 'date', ...($request->filled('starts_on') ? ['after_or_equal:starts_on'] : [])],
        ]);
        $discount = Discount::create([
            'code' => $data['code'], 'type' => $data['type'], 'value' => $data['type'] === 'shipping' ? 0 : ($data['type'] === 'percent' ? (int) $data['value'] : (int) round($data['value'] * 100)),
            'min_minor' => (int) round(($data['minimum'] ?? 0) * 100), 'max_uses' => $data['max_uses'] ?? null, 'starts_on' => $data['starts_on'] ?? null, 'ends_on' => $data['ends_on'] ?? null,
        ]);
        AuditLogger::log('discount.created', $discount);

        return back()->with('status', 'Discount code saved.');
    }

    public function toggle(Request $request, Discount $discount)
    {
        abort_unless($request->user()->canManageProducts(), 403);
        $discount->update(['active' => ! $discount->active]);

        return back()->with('status', 'Discount updated.');
    }

    public function destroy(Request $request, Discount $discount)
    {
        abort_unless($request->user()->canManageProducts(), 403);
        AuditLogger::log('discount.deleted', $discount);
        $discount->delete();

        return back()->with('status', 'Discount deleted.');
    }
}
