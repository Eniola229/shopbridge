<?php

namespace Tests\Feature;

use App\Mail\{BillingMail, OrderStatusMail};
use App\Models\{Admin, Connection, Coupon, Customer, Order, Payment, Plan, Product, Role, Shipment, Subscription, User};
use App\Services\Billing\Pricing;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Http, Mail};
use Tests\TestCase;

class StageFourTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private array $sent = [];

    private string $paidAmount = '10000';

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->withoutVite();
        $this->seed();
        config(['billing.bachs.secret_key' => 'sk_sandbox_x', 'billing.bachs.webhook_secrets' => ['whsec'], 'queue.default' => 'sync']);
        Http::fake(function ($r) {
            $this->sent[] = $r->method().' '.$r->url().' '.$r->body();
            $u = $r->url();

            return Http::response(match (true) {
                str_contains($u, 'paystack.co/transaction/initialize') => ['data' => ['authorization_url' => 'https://checkout.paystack.com/abc']],
                str_contains($u, 'paystack.co/transaction/verify') => ['data' => ['status' => 'success', 'amount' => (int) $this->paidAmount, 'currency' => $this->user->business()->currency]],
                str_contains($u, 'shipbubble.com/v1/shipping/address/validate') => ['data' => ['address_code' => 1]],
                str_contains($u, 'fetch_rates') => ['data' => ['request_token' => 't', 'couriers' => [['courier_id' => 'x', 'service_code' => 'x', 'courier_name' => 'Fast', 'total' => 3000, 'currency' => 'NGN']]]],
                str_contains($u, 'shipping/labels') => ['status' => 'success', 'data' => ['order_id' => 'SB-1', 'tracking_url' => 'https://track.test/1']],
                str_ends_with($u, '/v1/products') => ['id' => 'prod_'.count($this->sent)],
                str_ends_with($u, '/v1/checkout-sessions') => ['checkout_id' => 'chk', 'checkout_url' => 'https://checkout.bachs.io/c/x'],
                str_contains($u, '/v1/payments/') => ['status' => 'succeeded', 'amount' => '5.00', 'currency' => 'USD', 'subscription_id' => 'sub_1', 'invoice' => ['period_start' => now()->toIso8601String(), 'period_end' => now()->addMonth()->toIso8601String()]],
                default => [],
            });
        });
        $this->user = User::forceCreate(['name' => 'Ada', 'email' => 'ada@example.com', 'password' => 'Secret12345', 'email_verified_at' => now()]);
        $this->user->business();
        $this->actingAs($this->user);
    }

    private function bachs(string $type, array $data, int $n)
    {
        $body = json_encode(['id' => "evt_$n", 'type' => $type, 'created_at' => now()->toIso8601String(), 'data' => $data]);
        $t = time();

        return $this->call('POST', '/webhooks/bachs/platform', [], [], [], ['HTTP_X_BACHS_SIGNATURE_V2' => "t=$t,v1=".hash_hmac('sha256', "$t.$body", 'whsec')], $body);
    }

    public function test_coupon_once_then_full_price_invoice_pdf_and_upgrade(): void
    {
        [$one, $two] = Plan::orderBy('sort')->get()->all();
        $coupon = Coupon::create(['code' => 'HALF', 'type' => 'percent', 'value' => 50, 'duration' => 'once']);
        $pricing = app(Pricing::class);
        $one->update(['discount_type' => 'percent', 'discount_value' => 10]);
        $this->assertSame(900, $pricing->price($one, 'month'));
        $this->assertSame(500, $pricing->withCoupon($one, 'month', $coupon)[0]); // the better one, not both

        $this->post('/app/billing/checkout', ['plan_id' => $one->id, 'interval' => 'month', 'coupon' => 'half'])->assertOk();
        $sub = Subscription::firstOrFail();
        $this->assertSame([500, 1], [(int) $sub->amount_minor, (int) $sub->discount_left]);
        $product = $sub->bachs_product_id;
        $this->bachs('checkout.completed', ['mode' => 'subscription', 'reference' => $sub->id, 'subscription' => ['subscription_id' => 'sub_1'], 'customer' => ['customer_id' => 'cust']], 1)->assertOk();
        $this->bachs('customer.subscription.created', ['subscription_id' => 'sub_1', 'status' => 'active', 'product_id' => $product, 'current_period_start' => now()->toIso8601String(), 'current_period_end' => now()->addMonth()->toIso8601String()], 2)->assertOk();
        $this->assertSame(1, (int) $coupon->fresh()->redeemed);
        $this->assertSame(900, (int) $sub->fresh()->amount_minor);
        $this->assertNotEmpty(array_filter($this->sent, fn ($s) => str_starts_with($s, 'PATCH') && str_contains($s, '"proration_behavior":"none"')));

        $this->bachs('collection.succeeded', ['charge_id' => 'ch_1'], 3)->assertOk();
        $this->bachs('collection.succeeded', ['charge_id' => 'ch_1'], 4)->assertOk();
        $this->assertSame(1, DB::table('billing_invoices')->count());
        $id = DB::table('billing_invoices')->value('id');
        $this->get('/app/billing')->assertOk()->assertSee('Billing history')->assertSee('Switch to');
        $this->assertStringStartsWith('%PDF', $this->get("/app/billing/invoices/$id")->assertOk()->getContent());

        $this->post('/app/billing/change', ['plan_id' => $two->id, 'interval' => 'month'])->assertSessionHas('status');
        $this->assertNotEmpty(array_filter($this->sent, fn ($s) => str_contains($s, 'invoice_now')));

        DB::table('subscriptions')->update(['current_period_end' => now()->addDays(7)]);
        $this->artisan('shopbridge:billing-reminders');
        $this->artisan('shopbridge:billing-reminders');
        Mail::assertQueued(BillingMail::class, fn ($m) => $m->heading === 'Your subscription renews soon');
        $this->assertSame(1, DB::table('billing_notices')->count());
    }

    private function order(): Order
    {
        $p = Product::create(['name' => 'Mug', 'status' => 'active', 'type' => 'physical', 'price_minor' => 10000, 'currency' => $this->user->business()->currency, 'stock' => 5]);
        $c = Customer::create(['name' => 'Bo', 'email' => 'bo@example.com']);
        $this->post('/app/orders', ['customer_id' => $c->id, 'items' => [['choice' => $p->id, 'quantity' => 1]]])->assertSessionHasNoErrors();

        return Order::firstOrFail();
    }

    public function test_customer_pays_by_link_and_only_the_exact_amount_counts(): void
    {
        $this->post('/app/accounts/paystack', ['secret' => 'sk_test_merchant'])->assertSessionHasNoErrors();
        $c = Connection::firstOrFail();
        $this->assertStringNotContainsString('sk_test_merchant', DB::table('connections')->value('secret'));
        $this->get('/app/accounts')->assertOk()->assertDontSee('sk_test_merchant');
        $order = $this->order();
        $this->post("/app/orders/$order->id/paylink");
        $this->get("/app/orders/$order->id")->assertOk()->assertSee('Payment link');
        $token = $order->fresh()->pay_token;
        auth('web')->logout();

        $this->get("/pay/$token")->assertOk()->assertSee('Mug')->assertSee('Paystack');
        $this->post("/pay/$token", ['connection' => $c->id, 'email' => 'bo@example.com'])->assertOk()->assertSee('checkout.paystack.com');
        $ref = Payment::withoutGlobalScopes()->value('reference');
        $body = json_encode(['event' => 'charge.success', 'data' => ['reference' => $ref]]);
        $send = fn (string $sig) => $this->call('POST', "/webhooks/paystack/$c->id", [], [], [], ['HTTP_X_PAYSTACK_SIGNATURE' => $sig], $body);
        $send('forged')->assertStatus(400);
        $this->assertSame('pending_payment', $order->fresh()->status);
        $send(hash_hmac('sha512', $body, 'sk_test_merchant'))->assertOk();
        $send(hash_hmac('sha512', $body, 'sk_test_merchant'))->assertOk();
        $this->assertSame('paid', Order::withoutGlobalScopes()->value('status'));
        Mail::assertQueued(OrderStatusMail::class, 1);
    }

    public function test_underpayment_is_held_and_shipping_books_once(): void
    {
        $this->post('/app/accounts/paystack', ['secret' => 'sk']);
        $this->post('/app/accounts/shipbubble', ['secret' => 'sb', 'meta' => ['category_id' => '1']]);
        $order = $this->order();
        $this->post("/app/orders/$order->id/paylink");
        $token = $order->fresh()->pay_token;
        $this->paidAmount = '100';
        $this->post("/pay/$token", ['connection' => Connection::where('provider', 'paystack')->value('id'), 'email' => 'bo@example.com']);
        $this->get("/pay/$token/return/".Payment::withoutGlobalScopes()->value('reference'))->assertOk()->assertSee('needs the seller');
        $this->assertSame('pending_payment', Order::withoutGlobalScopes()->value('status'));

        app()->forgetInstance('tenancy.public');
        $a = ['name' => 'A', 'email' => 'a@b.co', 'phone' => '+234800', 'line' => '1 Road', 'city' => 'Lagos', 'country' => 'NG'];
        $this->post('/app/shipping/settings', ['from' => $a, 'flat' => 5])->assertSessionHasNoErrors();
        $this->post("/app/orders/$order->id/shipping/quote", ['to' => $a, 'connection' => Connection::where('provider', 'shipbubble')->value('id'), 'weight' => 1, 'length' => 10, 'width' => 10, 'height' => 10]);
        $quote = session('quote');
        $this->assertSame(300000, $quote['rates'][0]['cost_minor']);
        $this->get("/app/orders/$order->id/shipping")->assertOk();
        $choose = ['quote' => $quote['id'], 'rate' => $quote['rates'][0]['id']];
        $this->post("/app/orders/$order->id/shipping", $choose)->assertSessionHas('status');
        $this->post("/app/orders/$order->id/shipping", $choose)->assertSessionHas('error');
        $this->assertSame(1, Shipment::count());
    }

    public function test_admin_coupon_screen(): void
    {
        $this->actingAs(Admin::forceCreate(['role_id' => Role::where('name', 'Super Admin')->value('id'), 'name' => 'Root', 'email' => 'r@example.com', 'password' => 'Secret12345']), 'admin');
        $this->withoutMiddleware(\App\Http\Middleware\AdminAccess::class);
        $this->post('/admin/coupons', ['code' => 'save5', 'type' => 'fixed', 'value' => 5, 'duration' => 'forever'])->assertSessionHasNoErrors();
        $this->assertSame(500, (int) Coupon::value('value'));
        $this->get('/admin/coupons')->assertOk()->assertSee('SAVE5');
        $this->get('/admin/plans/create')->assertOk();
    }
}
