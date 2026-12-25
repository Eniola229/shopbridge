<?php

namespace Tests\Feature;

use App\Mail\BillingMail;
use App\Models\{Plan, Subscription, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Http, Mail};
use Tests\TestCase;

class BillingTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private string $paymentStatus = 'refunded';

    private int $cancels = 0;

    private int $events = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->withoutVite();
        $this->seed();
        config(['billing.bachs.secret_key' => 'sk_sandbox_x', 'billing.bachs.webhook_secrets' => ['whsec_test'], 'queue.default' => 'sync']);
        Http::fake(function ($request) {
            $url = $request->url();
            if ($request->method() === 'DELETE') {
                $this->cancels++;

                return Http::response([]);
            }

            return Http::response(match (true) {
                str_ends_with($url, '/v1/products') => ['id' => 'prod_1'],
                str_ends_with($url, '/v1/checkout-sessions') => ['checkout_id' => 'chk_1', 'checkout_url' => 'https://checkout.bachs.io/c/abc'],
                str_contains($url, '/v1/payments/') => ['status' => $this->paymentStatus, 'amount' => '10.00', 'subscription_id' => 'sub_1', 'invoice' => ['invoice_id' => 'inv_1', 'period_start' => now()->subDay()->toIso8601String(), 'period_end' => now()->addMonth()->toIso8601String()]],
                default => [],
            });
        });
        $this->post('/register', ['name' => 'Ada', 'email' => 'ada@example.com', 'password' => 'Secret12345', 'password_confirmation' => 'Secret12345', 'terms' => 1])->assertSessionHasNoErrors();
        $this->user = User::firstOrFail();
        $this->user->forceFill(['email_verified_at' => now()])->save();
        $this->actingAs($this->user);
    }

    private function hook(string $type, array $data, ?string $id = null, string $secret = 'whsec_test')
    {
        $body = json_encode(['id' => $id ?? 'evt_'.++$this->events, 'type' => $type, 'created_at' => now()->toIso8601String(), 'data' => $data]);
        $t = time();

        return $this->call('POST', '/webhooks/bachs/platform', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_BACHS_SIGNATURE_V2' => "t=$t,v1=".hash_hmac('sha256', "$t.$body", $secret)], $body);
    }

    private function subscribe(): Subscription
    {
        $plan = Plan::orderBy('sort')->first();
        $this->post('/app/billing/checkout', ['plan_id' => $plan->id, 'interval' => 'month', 'amount' => 1])->assertOk()->assertSee('https://checkout.bachs.io/c/abc');
        $sub = Subscription::firstOrFail();
        $this->assertSame(1000, (int) $sub->amount_minor);
        $this->get('/app/billing/return')->assertOk()->assertSee('Confirming');
        $this->get('/app/products')->assertRedirect('/app/billing'); // the redirect alone gives nothing
        $this->hook('checkout.completed', ['mode' => 'subscription', 'reference' => $sub->id, 'subscription' => ['subscription_id' => 'sub_1'], 'customer' => ['customer_id' => 'cust_1']])->assertOk();
        $this->hook('customer.subscription.created', ['subscription_id' => 'sub_1', 'status' => 'active', 'product_id' => 'prod_1', 'current_period_start' => now()->toIso8601String(), 'current_period_end' => now()->addMonth()->toIso8601String()])->assertOk();

        return $sub->fresh();
    }

    private function planId(): ?string
    {
        return DB::table('businesses')->where('id', $this->user->business()->id)->value('plan_id');
    }

    public function test_a_new_account_must_choose_a_plan_and_pay_on_bachs(): void
    {
        $this->get('/app')->assertRedirect('/app/billing');
        $this->get('/app/products')->assertRedirect('/app/billing');
        $this->get('/app/billing')->assertOk()->assertSee('Choose your plan');
        $this->get('/app/profile')->assertOk();
        $sub = $this->subscribe();
        $this->assertSame($sub->plan_id, $this->planId());
        $this->get('/app')->assertOk();
        $this->get('/app/billing/return')->assertRedirect('/app');
    }

    public function test_a_full_refund_removes_the_period_once_and_stays_removed(): void
    {
        $sub = $this->subscribe();
        $this->hook('refund.paid', ['charge_id' => 'ch_1', 'refunded_amount' => '10.00'], 'evt_refund')->assertOk();
        $this->assertSame('refunded', $sub->fresh()->status);
        $this->assertTrue($sub->fresh()->current_period_end->isPast());
        $this->assertNull($this->planId());
        $this->assertSame(1, $this->cancels);

        $this->hook('refund.paid', ['charge_id' => 'ch_1', 'refunded_amount' => '10.00'], 'evt_refund');
        $this->hook('customer.subscription.updated', ['subscription_id' => 'sub_1', 'status' => 'active']);
        $this->assertNull($this->planId());
        Mail::assertQueued(BillingMail::class, 1);
        // Their data stays readable, but nothing can be changed without a plan.
        $this->get('/app/products')->assertOk();
        $this->post('/app/products', ['name' => 'x'])->assertRedirect('/app/billing');
    }

    public function test_partial_refunds_keep_access_and_forged_webhooks_are_refused(): void
    {
        $sub = $this->subscribe();
        $this->paymentStatus = 'partially_refunded';
        $this->hook('refund.paid', ['charge_id' => 'ch_1', 'refunded_amount' => '4.00'])->assertOk();
        $this->assertSame($sub->plan_id, $this->planId());
        $this->assertSame(0, $this->cancels);
        $this->hook('customer.subscription.deleted', ['subscription_id' => 'sub_1'], null, 'wrong')->assertStatus(400);
        $this->assertSame($sub->plan_id, $this->planId());
        $this->hook('customer.subscription.deleted', ['subscription_id' => 'sub_1'])->assertOk();
        $this->assertNull($this->planId());
    }
}
