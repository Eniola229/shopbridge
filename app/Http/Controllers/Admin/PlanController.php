<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PlanController extends Controller
{
    public function index()
    {
        $this->authorize('plans.edit');

        return view('admin.plans.index', ['plans' => Plan::orderBy('sort')->get()]);
    }

    public function form(?Plan $plan = null)
    {
        $this->authorize('plans.edit');

        return view('admin.plans.form', ['plan' => $plan ?? new Plan(['yearly_discount' => 20, 'active' => true])]);
    }

    public function save(Request $request, ?Plan $plan = null)
    {
        $this->authorize('plans.edit');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'], 'badge' => ['nullable', 'string', 'max:30'], 'description' => ['nullable', 'string', 'max:255'],
            'sort' => ['required', 'integer', 'min:0', 'max:1000'], 'price' => ['required', 'numeric', 'min:0', 'max:100000'],
            'yearly_discount' => ['required', 'integer', 'min:0', 'max:90'], 'trial_days' => ['required', 'integer', 'min:0', 'max:90'], 'items' => ['nullable', 'string', 'max:3000'],
            'discount_type' => ['nullable', 'in:percent,fixed'], 'discount_value' => ['nullable', 'required_with:discount_type', 'numeric', 'min:0', 'max:100000'], 'discount_from' => ['nullable', 'date'], 'discount_to' => ['nullable', 'date', 'after_or_equal:discount_from'],
        ]);
        $plan ??= new Plan();
        $before = $plan->only(['monthly_minor', 'active']);
        $plan->fill([
            'name' => $data['name'], 'badge' => $data['badge'] ?? null, 'description' => $data['description'] ?? null, 'sort' => $data['sort'],
            'slug' => $plan->slug ?? Str::slug($data['name']).'-'.Str::lower(Str::random(5)),
            'active' => $request->boolean('active'), 'monthly_minor' => (int) round($data['price'] * 100), 'yearly_discount' => $data['yearly_discount'], 'trial_days' => $data['trial_days'],
            'discount_type' => $data['discount_type'] ?? null,
            'discount_value' => (int) round((float) ($data['discount_value'] ?? 0) * (($data['discount_type'] ?? null) === 'fixed' ? 100 : 1)),
            'discount_from' => $data['discount_from'] ?? null, 'discount_to' => $data['discount_to'] ?? null,
            'items' => array_values(array_filter(array_map('trim', explode("\n", $data['items'] ?? '')))),
        ])->save();
        // A new plan gets a row for every feature, all off, ready to tick.
        (new \Database\Seeders\FeatureSeeder())->run();
        AuditLogger::log('plan.saved', null, $before, $plan->only(['monthly_minor', 'active']) + ['plan' => $plan->slug]);

        return redirect()->route('admin.plans.index')->with('status', $plan->name.' is saved.');
    }

    public function destroy(Plan $plan)
    {
        $this->authorize('plans.edit');
        if (DB::table('businesses')->where('plan_id', $plan->id)->exists()) {
            $plan->update(['active' => false]);

            return back()->with('status', 'Businesses are on this plan, so it was switched off and not deleted.');
        }
        $plan->delete();
        AuditLogger::log('plan.deleted', null, ['plan' => $plan->slug], []);

        return back()->with('status', 'Plan deleted.');
    }
}
