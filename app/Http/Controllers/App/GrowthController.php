<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Discount;
use App\Models\Product;
use App\Services\Growth\Automations;
use App\Services\Growth\Gate;
use App\Services\Growth\Loyalty;
use App\Services\Growth\Segments;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class GrowthController extends Controller
{
    public function index()
    {
        $business = $this->business();
        $campaigns = DB::table('campaigns')->where('business_id', $business->id)->orderByDesc('created_at')->limit(30)->get()->map(function ($c) {
            $rows = DB::table('campaign_recipients')->where('campaign_id', $c->id);
            $c->sent = (clone $rows)->where('status', 'sent')->count();
            $c->skipped = (clone $rows)->whereIn('status', ['skipped', 'failed'])->count();
            $c->opened = DB::table('email_messages')->whereIn('message_id', (clone $rows)->whereNotNull('message_id')->pluck('message_id'))->whereIn('status', ['opened', 'unique_opened', 'click'])->count();
            $c->orders = $c->discount_code ? DB::table('orders')->where('business_id', $c->business_id)->where('discount_code', $c->discount_code)->where('created_at', '>=', $c->created_at)->whereIn('status', Segments::PAID)->count() : 0;

            return $c;
        });
        $blocked = fn (string $f) => Gate::why($business->id, $f);

        return view('app.growth.index', [
            'manage' => auth('web')->user()->canManageProducts(),
            'blocked' => ['automation' => $blocked('automation'), 'campaigns' => $blocked('campaigns'), 'loyalty_referrals' => $blocked('loyalty_referrals'), 'newsletters' => $blocked('newsletters')],
            'types' => Automations::TYPES,
            'settings' => collect(Automations::TYPES)->map(fn ($t, $k) => Automations::settings($business->id, $k)),
            'sentCounts' => DB::table('automation_sends')->where('business_id', $business->id)->where('status', 'sent')->groupBy('key')->selectRaw('`key`, count(*) as n')->pluck('n', 'key'),
            'campaigns' => $campaigns, 'segments' => Segments::NAMES,
            'counts' => collect(Segments::NAMES)->map(fn ($n, $k) => Segments::query($business->id, $k)->count()),
            'codes' => Discount::where('active', true)->pluck('code'),
            'loyalty' => Loyalty::settings($business->id), 'business' => $business,
        ]);
    }

    public function automation(Request $request, string $key)
    {
        abort_unless(isset(Automations::TYPES[$key]), 404);
        $business = $this->allow('automation');
        $data = $request->validate(['wait' => ['nullable', 'integer', 'min:1', 'max:365'], 'message' => ['required', 'string', 'max:900']]);
        $this->store($business, $key, $request->boolean('enabled'), ['wait' => $data['wait'] ?? Automations::TYPES[$key][2], 'message' => $data['message']]);

        return back()->with('status', 'Automation saved.');
    }

    public function loyalty(Request $request)
    {
        $business = $this->allow('loyalty_referrals');
        $data = $request->validate(['orders' => ['required', 'integer', 'min:2', 'max:50'], 'reward' => ['required', 'integer', 'min:1', 'max:90'], 'friend' => ['required', 'integer', 'min:1', 'max:90']]);
        $this->store($business, 'loyalty', $request->boolean('enabled'), array_map('intval', $data));

        return back()->with('status', 'Loyalty settings saved.');
    }

    public function campaign(Request $request)
    {
        $business = $this->allow('campaigns');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'], 'channel' => ['required', Rule::in(['auto', 'email', 'chat'])], 'segment' => ['required', 'string', 'max:40'],
            'subject' => ['nullable', 'string', 'max:190'], 'body' => ['required', 'string', 'max:900'],
            'discount_code' => ['nullable', Rule::exists('discounts', 'code')->where('business_id', $business)],
            'scheduled_at' => ['nullable', 'date'],
        ]);
        abort_unless(isset(Segments::NAMES[$data['segment']]) || str_starts_with($data['segment'], 'tag:'), 422);
        $when = empty($data['scheduled_at']) ? now() : \Illuminate\Support\Carbon::parse($data['scheduled_at'], $request->user()->timezone)->utc();
        DB::table('campaigns')->insert(['id' => (string) Str::orderedUuid(), 'business_id' => $business, 'status' => 'scheduled', 'scheduled_at' => $when, 'created_at' => now(), 'updated_at' => now()]
            + collect($data)->except('scheduled_at')->all());

        return back()->with('status', 'Campaign scheduled.');
    }

    public function cancel(string $campaign)
    {
        abort_unless(auth('web')->user()->canManageProducts(), 403);
        DB::table('campaigns')->where('id', $campaign)->where('business_id', $this->business()->id)->whereIn('status', ['scheduled', 'sending'])->update(['status' => 'cancelled', 'updated_at' => now()]);

        return back()->with('status', 'Campaign cancelled. Messages already sent stay sent.');
    }

    /** Consent, stock alerts and referral code for one customer. */
    public function customer(Request $request, Customer $customer, Loyalty $loyalty)
    {
        abort_if($request->user()->businessRole() === 'viewer', 403);
        $data = $request->validate(['action' => ['required', Rule::in(['consent', 'optout', 'alert', 'referral'])], 'product_id' => ['required_if:action,alert', 'nullable', 'uuid']]);
        if ($data['action'] === 'consent') {
            $customer->forceFill(['marketing_consent_at' => now(), 'marketing_opt_out_at' => null])->save();
        } elseif ($data['action'] === 'optout') {
            $customer->forceFill(['marketing_consent_at' => null, 'marketing_opt_out_at' => now()])->save();
        } elseif ($data['action'] === 'alert') {
            $this->allow('automation');
            $product = Product::findOrFail($data['product_id']);
            DB::table('stock_alerts')->updateOrInsert(['customer_id' => $customer->id, 'product_id' => $product->id],
                ['id' => (string) Str::orderedUuid(), 'business_id' => $customer->business_id, 'sent_at' => null, 'created_at' => now(), 'updated_at' => now()]);
        } else {
            $this->allow('loyalty_referrals');
            $loyalty->referralCode($customer);
        }

        return back()->with('status', 'Saved.');
    }

    /** The shop's own Brevo account: copies customers who agreed to marketing into a list there. */
    public function brevo(Request $request)
    {
        abort_unless($request->user()->isBusinessOwner(), 403);
        $business = $this->business();
        if ($request->boolean('disconnect')) {
            $business->forceFill(['brevo_key' => null, 'brevo_list_id' => null])->save();

            return back()->with('status', 'Brevo disconnected.');
        }
        $this->allow('newsletters');
        $data = $request->validate(['api_key' => [$business->brevo_key ? 'nullable' : 'required', 'string', 'max:200'], 'list_id' => ['required', 'integer', 'min:1']]);
        $key = ! empty($data['api_key']) ? $data['api_key'] : Crypt::decryptString($business->brevo_key);
        $people = Customer::whereNotNull('marketing_consent_at')->whereNull('marketing_opt_out_at')->whereNotNull('email')->limit(200)->orderByDesc('marketing_consent_at')->get();
        $check = Http::withHeaders(['api-key' => $key])->timeout(10)->get('https://api.brevo.com/v3/contacts/lists/'.(int) $data['list_id']);
        if ($check->failed()) {
            return back()->with('error', 'Brevo did not accept that key or list (HTTP '.$check->status().').');
        }
        $business->forceFill(['brevo_key' => Crypt::encryptString($key), 'brevo_list_id' => $data['list_id']])->save();
        $ok = 0;
        foreach ($people as $c) {
            $ok += Http::withHeaders(['api-key' => $key])->timeout(10)->post('https://api.brevo.com/v3/contacts',
                ['email' => $c->email, 'listIds' => [(int) $data['list_id']], 'updateEnabled' => true])->successful() ? 1 : 0;
        }

        return back()->with('status', 'Connected. '.$ok.' of '.$people->count().' customers copied to your Brevo list.');
    }

    private function business()
    {
        return auth('web')->user()->business();
    }

    /** Managers and owners only, and only when the plan allows it. */
    private function allow(string $feature): string
    {
        abort_unless(auth('web')->user()->canManageProducts(), 403);
        $id = $this->business()->id;
        if ($why = Gate::why($id, $feature)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['growth' => $why]);
        }

        return $id;
    }

    private function store(string $business, string $key, bool $enabled, array $config): void
    {
        $where = ['business_id' => $business, 'key' => $key];
        DB::table('automations')->insertOrIgnore($where + ['id' => (string) Str::orderedUuid(), 'created_at' => now()]);
        DB::table('automations')->where($where)->update(['enabled' => $enabled, 'config' => json_encode($config), 'updated_at' => now()]);
    }
}
