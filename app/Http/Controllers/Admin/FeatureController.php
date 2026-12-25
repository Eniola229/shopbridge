<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class FeatureController extends Controller
{
    public function index()
    {
        $this->authorize('features.manage');

        return view('admin.features.index', [
            'plans' => Plan::orderBy('sort')->get(),
            'features' => DB::table('features')->orderBy('sort')->get(),
            'cells' => DB::table('plan_features')->get()->keyBy(fn ($r) => $r->plan_id.'|'.$r->feature_key),
        ]);
    }

    /** One plan's column at a time, which also keeps the form under PHP's field limit. */
    public function update(Request $request, Plan $plan)
    {
        $this->authorize('features.manage');
        $data = $request->validate(['on' => ['nullable', 'array'], 'quota' => ['nullable', 'array'], 'quota.*' => ['nullable', 'integer', 'min:0', 'max:1000000000']]);
        $snapshot = fn () => DB::table('plan_features')->where('plan_id', $plan->id)->get()->mapWithKeys(fn ($r) => [$r->feature_key => $r->enabled ? ($r->quota ?? 'on') : 'off'])->all();
        $before = $snapshot();
        DB::transaction(function () use ($plan, $data) {
            foreach (DB::table('features')->get() as $f) {
                $quota = $data['quota'][$f->key] ?? null;
                DB::table('plan_features')->updateOrInsert(['plan_id' => $plan->id, 'feature_key' => $f->key], [
                    'enabled' => ! empty($data['on'][$f->key]), 'quota' => $f->unit && $quota !== null ? (int) $quota : null,
                ]);
            }
        });
        $after = $snapshot();
        AuditLogger::log('features.plan', null, array_diff_assoc($before, $after), array_diff_assoc($after, $before) + ['plan' => $plan->slug]);

        return back()->with('status', $plan->name.' features saved. They apply now.');
    }

    public function status(Request $request, string $feature)
    {
        $this->authorize('features.manage');
        abort_unless(DB::table('features')->where('key', $feature)->exists(), 404);
        $data = $request->validate(['status' => ['required', Rule::in(['active', 'paused', 'retired'])], 'message' => ['nullable', 'string', 'max:255'], 'resume_at' => ['nullable', 'date']]);
        DB::table('features')->where('key', $feature)->update(['status' => $data['status'], 'message' => $data['message'] ?? null, 'resume_at' => $data['resume_at'] ?? null]);
        AuditLogger::log('features.status', null, [], ['feature' => $feature] + $data);

        return back()->with('status', 'Feature status saved.');
    }

    /** A grant, a block or a different limit for one customer's businesses. */
    public function override(Request $request, User $customer)
    {
        $this->authorize('features.manage');
        $data = $request->validate([
            'feature_key' => ['required', Rule::exists('features', 'key')], 'mode' => ['required', Rule::in(['grant', 'revoke', 'remove'])],
            'quota' => ['nullable', 'integer', 'min:0'], 'reason' => ['required', 'string', 'max:255'], 'expires_at' => ['nullable', 'date', 'after:now'],
        ]);
        $owned = DB::table('business_members')->where('user_id', $customer->id)->where('role', 'owner')->pluck('business_id');
        foreach ($owned as $businessId) {
            $where = ['business_id' => $businessId, 'feature_key' => $data['feature_key']];
            DB::table('feature_overrides')->where($where)->delete();
            if ($data['mode'] !== 'remove') {
                DB::table('feature_overrides')->insert($where + ['id' => (string) Str::uuid7(), 'enabled' => $data['mode'] === 'grant', 'quota' => $data['quota'] ?? null, 'reason' => $data['reason'], 'expires_at' => $data['expires_at'] ?? null, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
        AuditLogger::log('features.override', $customer, [], $data);

        return back()->with('status', $owned->isEmpty() ? 'This user owns no business yet.' : 'Saved.');
    }
}
