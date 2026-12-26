<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Jobs\ProcessBachsEvent;
use App\Models\Plan;
use App\Models\Subscription;
use App\Services\Billing\BachsClient;
use App\Models\Coupon;
use App\Services\Billing\Pricing;
use App\Support\Brand;
use App\Support\InvoicePdf;
use App\Services\Billing\Subscriptions;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class BillingController extends Controller
{
    public function plans(Request $request, BachsClient $bachs, Subscriptions $subscriptions)
    {
        $business = $request->user()->business();
        $planId = DB::table('businesses')->where('id', $business->id)->value('plan_id');
        // Paid, came back later, and the queue has still not handled the webhook.
        if (! $planId && $this->confirm($business->id, $subscriptions)) {
            return redirect()->route('app.dashboard')->with('status', 'Your plan is active.');
        }

        $sub = Subscription::where('business_id', $business->id)->where('status', '!=', 'pending')->latest('updated_at')->first();
        // The switch opens on what the customer pays today, unless the link asks for the other one.
        $interval = in_array($request->query('interval'), ['month', 'year'], true) ? $request->query('interval') : ($sub?->interval === 'year' ? 'year' : 'month');

        // With no plan there is nothing else to navigate to, so the page stands alone.
        return view($planId ? 'app.billing.plans' : 'app.billing.choose', [
            'hadPlan' => Subscription::where('business_id', $business->id)->where('status', '!=', 'pending')->exists(),
            'plans' => Plan::where('active', true)->orderBy('sort')->get(),
            'current' => $planId ? Plan::find($planId) : null,
            'sub' => $sub,
            'interval' => $interval,
            'owner' => $request->user()->isBusinessOwner(),
            'ready' => $bachs->configured(),
            'pricing' => app(Pricing::class),
            'invoices' => DB::table('billing_invoices')->where('business_id', $business->id)->orderByDesc('paid_at')->limit(24)->get(),
            'trialUsed' => (bool) $request->user()->trial_used_at,
        ]);
    }

    public function checkout(Request $request, Subscriptions $subscriptions, BachsClient $bachs)
    {
        abort_unless($request->user()->isBusinessOwner(), 403);
        $data = $request->validate(['plan_id' => ['required', 'uuid'], 'interval' => ['required', Rule::in(['month', 'year'])], 'coupon' => ['nullable', 'string', 'max:40']]);
        $plan = Plan::where('active', true)->findOrFail($data['plan_id']);
        $business = $request->user()->business()->id;
        if ($covering = $this->coveringBusiness($request)) {
            return $covering;
        }
        if (Subscription::where('business_id', $business)->whereIn('status', Subscription::LIVE)->exists()) {
            return back()->with('error', 'You already have a subscription. Use Manage billing.');
        }
        if ($plan->monthly_minor === 0) {
            DB::table('businesses')->where('id', $business)->update(['plan_id' => $plan->id]);
            \App\Services\Stores::sync($business);

            return redirect()->route('app.dashboard')->with('status', 'You are on '.$plan->name.'.');
        }
        abort_unless($bachs->configured(), 503, 'Online payment is not set up yet.');
        $coupon = empty($data['coupon']) ? null : Coupon::where('code', strtoupper(trim($data['coupon'])))->first();
        if (! empty($data['coupon']) && ! $coupon?->usableFor($plan)) {
            return back()->with('error', 'That code cannot be used on this plan.');
        }
        try {
            // The amount comes from the stored plan, never from the browser.
            $url = $subscriptions->checkout($request->user(), $business, $plan, $data['interval'], $coupon);
        } catch (\Throwable $e) {
            report($e);

            return back()->with('error', 'Payment could not be started. Please try again.');
        }

        \App\Services\Tracking\Tracking::event('checkout_started', $request->user(), ['value' => app(Pricing::class)->withCoupon($plan, $data['interval'], $coupon)[0] / 100, 'currency' => 'USD']);

        // A page that moves on by itself, because the security policy stops a form redirecting off-site.
        return view('app.billing.go', ['url' => $url]);
    }

    public function change(Request $request, Subscriptions $subscriptions)
    {
        abort_unless($request->user()->isBusinessOwner(), 403);
        $data = $request->validate(['plan_id' => ['required', 'uuid'], 'interval' => ['required', Rule::in(['month', 'year'])]]);
        $plan = Plan::where('active', true)->where('monthly_minor', '>', 0)->findOrFail($data['plan_id']);
        if ($covering = $this->coveringBusiness($request)) {
            return $covering;
        }
        $sub = Subscription::where('business_id', $request->user()->business()->id)->whereIn('status', ['active', 'trialing'])->whereNotNull('bachs_subscription_id')->latest()->firstOrFail();
        if ($sub->plan_id === $plan->id && $sub->interval === $data['interval']) {
            return back()->with('error', 'You are already on that plan.');
        }
        try {
            $subscriptions->change($sub, $plan, $data['interval']);
        } catch (\Throwable $e) {
            report($e);

            return back()->with('error', 'The plan could not be changed. Please try again.');
        }

        return back()->with('status', 'Change sent. It shows here as soon as payment is confirmed.');
    }

    /** A covered shop has no billing of its own: move to the shop that pays. */
    private function coveringBusiness(Request $request)
    {
        $payer = $request->user()->business()->covered_by;
        if (! $payer) {
            return null;
        }
        $request->user()->switchBusiness($payer);

        return redirect()->route('app.billing.plans')->with('status', 'This shop is covered by your main plan. You are now in the shop that pays, so change the plan here.');
    }

    public function invoice(Request $request, string $invoice)
    {
        abort_unless($request->user()->isBusinessOwner(), 403);
        $row = DB::table('billing_invoices')->where('business_id', $request->user()->business()->id)->where('id', $invoice)->first();
        abort_unless($row, 404);
        $date = fn ($v) => Carbon::parse($v)->format('j M Y');
        $pdf = InvoicePdf::make([
            'brand' => Brand::name(),
            'logo' => Brand::logo('light'),
            'email' => Brand::supportEmail(),
            'number' => $row->number,
            'date' => $date($row->paid_at),
            'status' => 'Paid',
            'customer' => $request->user()->business()->name,
            'customer_email' => $request->user()->email,
            'description' => $row->plan_name.' plan subscription',
            'period' => $row->period_start && $row->period_end ? 'Billing period: '.$date($row->period_start).' to '.$date($row->period_end) : null,
            'amount' => $row->currency.' '.number_format($row->amount_minor / 100, 2),
            'refunded' => $row->refunded_at ? $date($row->refunded_at) : null,
        ]);

        return response($pdf, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="'.$row->number.'.pdf"']);
    }

    public function return(Request $request, Subscriptions $subscriptions)
    {
        $business = $request->user()->business()->id;
        if ($this->confirm($business, $subscriptions)) {
            return redirect()->route('app.dashboard')->with('status', 'Your plan is active.');
        }
        $started = Subscription::where('business_id', $business)->where('status', 'pending')->latest()->value('created_at');

        return view('app.billing.return', [
            'slow' => $started && now()->subMinutes(2)->gt($started),
            'hadPlan' => Subscription::where('business_id', $business)->where('status', '!=', 'pending')->exists(),
        ]);
    }

    /**
     * True once the business has a plan. If not, handles any signed Bachs webhooks already saved for its
     * pending checkouts, so a stopped queue worker cannot leave a paying customer waiting.
     * The plan still comes only from the webhook, never from the browser.
     */
    private function confirm(string $businessId, Subscriptions $subscriptions): bool
    {
        $hasPlan = fn () => DB::table('businesses')->where('id', $businessId)->whereNotNull('plan_id')->exists();
        if ($hasPlan()) {
            return true;
        }
        $pending = Subscription::where('business_id', $businessId)->where('status', 'pending')->latest()->limit(5)->pluck('id');
        foreach ($pending as $id) {
            // Two passes: "checkout.completed" teaches us the Bachs subscription id that later events carry.
            for ($pass = 0; $pass < 2; $pass++) {
                $bachsId = Subscription::whereKey($id)->value('bachs_subscription_id');
                $events = DB::table('webhook_events')->where('provider', 'bachs')->whereNull('processed_at')
                    ->where(fn ($q) => $q->where('payload', 'like', '%'.$id.'%')
                        ->when($bachsId, fn ($q) => $q->orWhere('payload', 'like', '%'.$bachsId.'%')))
                    ->orderBy('created_at')->pluck('event_id');
                foreach ($events as $event) {
                    try {
                        (new ProcessBachsEvent($event))->handle($subscriptions);
                    } catch (\Throwable $e) {
                        report($e); // also saved on the event's "error" column
                    }
                }
            }
        }

        return $hasPlan();
    }

    public function portal(Request $request, BachsClient $bachs)
    {
        abort_unless($request->user()->isBusinessOwner(), 403);
        $customer = Subscription::where('business_id', $request->user()->business()->id)->whereNotNull('bachs_customer_id')->latest()->value('bachs_customer_id');
        abort_unless($customer, 404);
        try {
            return view('app.billing.go', ['url' => $bachs->portalUrl($customer)]);
        } catch (\Throwable $e) {
            report($e);

            return back()->with('error', 'The billing page could not be opened. Please try again.');
        }
    }
}
