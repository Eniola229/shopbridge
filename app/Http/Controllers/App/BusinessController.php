<?php

namespace App\Http\Controllers\App;

use App\Models\Business;
use App\Models\BusinessMember;
use App\Models\User;
use App\Services\Stores;
use App\Support\DeliveryZones;
use App\Http\Controllers\Controller;
use App\Models\Upload;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class BusinessController extends Controller
{
    public function index(Request $request, Stores $stores)
    {
        $user = $request->user();
        $user->business(); // makes the first business for a brand new account
        $roles = DB::table('business_members')->where('user_id', $user->id)->pluck('role', 'business_id');
        $q = trim((string) $request->query('q'));

        return view('app.businesses.index', [
            'businesses' => Business::whereIn('id', $roles->keys())
                ->when($q !== '', fn ($query) => $query->where('name', 'like', '%'.addcslashes($q, '%_\\').'%'))
                ->orderBy('created_at')->paginate(20)->withQueryString(),
            'roles' => $roles,
            'current' => $user->business()->id,
            'allowance' => $stores->allowance($user->id),
        ]);
    }

    public function create(Request $request, Stores $stores)
    {
        if (! $stores->allowance($request->user()->id)['canAdd']) {
            return redirect()->route('app.business.index')->with('error', 'Your plan has no room for another business.');
        }

        return view('app.businesses.form', ['business' => new Business()]);
    }

    public function store(Request $request, Stores $stores)
    {
        $data = $this->data($request, new Business());
        $user = $request->user();
        $business = DB::transaction(function () use ($user, $data, $stores) {
            User::whereKey($user->id)->lockForUpdate()->first(); // two requests cannot pass the limit together
            $allowance = $stores->allowance($user->id);
            if (! $allowance['canAdd']) {
                throw ValidationException::withMessages(['name' => 'Your plan has no room for another business.']);
            }
            $business = new Business();
            $business->forceFill($data + [
                'owner_id' => $user->id, 'currency' => config('shopbridge.currency'),
                'plan_id' => $allowance['payer']?->plan_id, 'covered_by' => $allowance['payer']?->id,
            ])->save();
            BusinessMember::create(['business_id' => $business->id, 'user_id' => $user->id, 'role' => 'owner']);

            return $business;
        });
        AuditLogger::log('business.created', $business);
        $user->switchBusiness($business->id);

        return redirect()->route('app.business.index')->with('status', $business->name.' added. You are now working in it.');
    }

    /** Switches to the chosen business, then opens its form. */
    public function open(Request $request, string $business)
    {
        $request->user()->switchBusiness($business);

        return redirect()->route('app.business.edit');
    }

    public function edit(Request $request)
    {
        return view('app.businesses.form', ['business' => $request->user()->business()]);
    }

    public function update(Request $request)
    {
        abort_unless($request->user()->isBusinessOwner(), 403);
        $business = $request->user()->business();
        $business->forceFill($this->data($request, $business))->save();
        AuditLogger::log('business.updated', $business);

        return back()->with('status', 'Business profile saved.');
    }

    private function data(Request $request, Business $business): array
    {
        $text = ['nullable', 'string', 'max:5000'];
        $data = $request->validate([
            'name' => ['required', 'string', 'max:190'], 'description' => $text, 'category' => ['nullable', 'string', 'max:80'],
            'phone' => ['nullable', 'string', 'max:40'], 'address' => $text, 'return_policy' => $text, 'refund_policy' => $text,
            'logo_key' => ['nullable', 'string', Rule::in(Upload::where('purpose', 'product')->whereNotNull('verified_at')->pluck('r2_key')->push($business->logo_key)->filter())],
        ]);
        $request->validate(['tax_rates' => ['nullable', 'string', 'max:3000']]);
        if ($request->has('tax_rates')) {
            $rates = [];
            foreach (preg_split('/\R/', trim((string) $request->input('tax_rates'))) as $line) {
                if (trim($line) === '') {
                    continue;
                }
                if (! preg_match('/^\s*([A-Za-z]{2}|\*)\s*=\s*(\d{1,2}(\.\d{1,2})?)\s*%?\s*$/', $line, $m)) {
                    throw ValidationException::withMessages(['tax_rates' => 'Write each tax line like NG=7.5 or *=0.']);
                }
                $rates[strtoupper($m[1])] = (float) $m[2];
            }
            $data['tax_rates'] = $rates ? json_encode($rates) : null;
        }
        $request->validate(['delivery_zones' => ['nullable', 'string', 'max:5000']]);
        if ($request->has('delivery_zones')) {
            $zones = DeliveryZones::parse((string) $request->input('delivery_zones'));
            $data['delivery_zones'] = $zones ? json_encode($zones) : null;
            $data['tax_inclusive'] = $request->boolean('tax_inclusive');
            $data['tax_shipping'] = $request->boolean('tax_shipping');
        }
        return $data;
    }
}
