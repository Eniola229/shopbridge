<?php

namespace Tests\Feature;

use App\Mail\DownloadMail;
use App\Mail\LowStockMail;
use App\Mail\OrderStatusMail;
use App\Models\BusinessMember;
use App\Models\Customer;
use App\Models\Discount;
use App\Models\Download;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductFile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class CommerceTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Customer $customer;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->owner = $this->user('owner@example.com');
        $this->actingAs($this->owner);
        $this->owner->business();
        $this->customer = Customer::create(['name' => 'Ada', 'email' => 'ada@example.com', 'country' => 'NG']);
    }

    private function user(string $email): User
    {
        return User::forceCreate(['name' => 'Test Person', 'email' => $email, 'password' => 'Secret12345x', 'email_verified_at' => now()]);
    }

    private function product(array $more = []): Product
    {
        return Product::create($more + ['name' => 'Bag', 'price_minor' => 1000, 'currency' => $this->owner->business()->currency, 'stock' => 10, 'status' => 'active', 'variants' => []]);
    }

    private function order(string $choice, int $qty, array $more = [])
    {
        return $this->post('/app/orders', $more + ['customer_id' => $this->customer->id, 'items' => [['choice' => $choice, 'quantity' => $qty]]]);
    }

    private function move(Order $order, string $to)
    {
        return $this->post("/app/orders/{$order->id}/status", ['status' => $to, 'notify' => 1]);
    }

    public function test_order_takes_stock_and_cancel_returns_it(): void
    {
        $p = $this->product();
        $this->order($p->id, 3)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(7, $p->fresh()->stock);
        $this->move(Order::first(), 'cancelled')->assertSessionHasNoErrors();
        $this->assertSame(10, $p->fresh()->stock);
        $this->assertSame([-3, 3], DB::table('inventory_movements')->orderBy('id')->pluck('change')->map(fn ($c) => (int) $c)->all());
        Mail::assertQueued(OrderStatusMail::class);
    }

    public function test_option_uses_its_own_price_and_stock(): void
    {
        $p = $this->product(['variants' => [['id' => 'big', 'name' => 'Big', 'price_minor' => 2500, 'stock' => 4]]]);
        $this->order($p->id, 1)->assertSessionHasErrors('items'); // an option must be chosen
        $this->order($p->id.'|big', 2)->assertSessionHasNoErrors();
        $this->assertSame(5000, Order::first()->total_minor);
        $this->assertSame(2, $p->fresh()->variants[0]['stock']);
        $this->assertSame(10, $p->fresh()->stock);
        $this->order($p->id.'|big', 3)->assertSessionHasErrors('items');
        $this->assertSame(1, Order::count());
    }

    public function test_deleted_product_still_gets_stock_back(): void
    {
        $p = $this->product();
        $this->order($p->id, 2);
        $p->delete();
        $this->move(Order::first(), 'cancelled')->assertSessionHasNoErrors();
        $this->assertSame(10, Product::withTrashed()->find($p->id)->stock);
    }

    public function test_drafts_cannot_be_ordered_and_refund_after_shipping_keeps_stock(): void
    {
        $this->order($this->product(['status' => 'draft'])->id, 1)->assertSessionHasErrors('items');
        $p = $this->product();
        $this->order($p->id, 1);
        $order = Order::first();
        foreach (['paid', 'processing', 'ready_for_shipment', 'shipped', 'refunded'] as $s) {
            $this->move($order, $s)->assertSessionHasNoErrors();
        }
        $this->assertSame(9, $p->fresh()->stock);
        $this->move($order, 'paid')->assertSessionHasErrors('status');
    }

    public function test_discount_tax_and_editing(): void
    {
        $this->owner->business()->update(['tax_rates' => json_encode(['NG' => 10])]);
        $this->owner->forgetBusiness();
        $this->post('/app/discounts', ['code' => 'save', 'type' => 'percent', 'value' => 50, 'max_uses' => 1])->assertSessionHasNoErrors();
        $p = $this->product();
        $this->order($p->id, 2, ['discount_code' => 'save'])->assertSessionHasNoErrors();
        $order = Order::first();
        $this->assertSame([1000, 100, 1100], [$order->discount_minor, $order->tax_minor, $order->total_minor]);
        $this->order($p->id, 1, ['discount_code' => 'SAVE'])->assertSessionHasErrors('discount_code');
        $this->put("/app/orders/{$order->id}", ['discount_code' => 'SAVE', 'items' => [['choice' => $p->id, 'quantity' => 4]]])->assertSessionHasNoErrors();
        $this->assertSame(2200, $order->fresh()->total_minor);
        $this->assertSame(6, $p->fresh()->stock);
        $this->assertSame(1, Discount::first()->used);
        $this->move($order, 'cancelled');
        $this->assertSame(0, Discount::first()->used);
    }

    public function test_editing_a_product_does_not_undo_sales(): void
    {
        $p = $this->product();
        $this->order($p->id, 3);
        // The form was opened when stock was 10.
        $form = ['name' => 'Bag', 'price' => '10', 'stock' => '10', 'stock_was' => '10', 'status' => 'active', 'type' => 'physical'];
        $this->put("/app/products/{$p->id}", $form)->assertSessionHasNoErrors();
        $this->assertSame(7, $p->fresh()->stock);
        $this->put("/app/products/{$p->id}", ['stock' => '20'] + $form);
        $this->assertSame(20, $p->fresh()->stock);
    }

    public function test_inventory_adjustment_and_low_stock_email(): void
    {
        $p = $this->product(['low_stock' => 5]);
        $this->post("/app/inventory/{$p->id}", ['change' => -6, 'reason' => 'damaged'])->assertSessionHasNoErrors();
        $this->assertSame(4, $p->fresh()->stock);
        Mail::assertQueued(LowStockMail::class, 1);
        $this->post("/app/inventory/{$p->id}", ['change' => -9, 'reason' => 'damaged'])->assertSessionHasErrors('items');
        $this->get('/app/inventory?low=1')->assertOk()->assertSee('Low stock');
        $this->get('/app/inventory-export')->assertOk();
    }

    public function test_paid_digital_order_sends_a_limited_link(): void
    {
        $p = $this->product(['type' => 'digital', 'stock' => null]);
        ProductFile::create(['product_id' => $p->id, 'r2_key' => 'k/a.pdf', 'name' => 'a.pdf', 'size' => 10, 'verified_at' => now()]);
        $this->order($p->id, 1);
        Mail::assertNotQueued(DownloadMail::class);
        $order = Order::first();
        $this->move($order, 'paid');
        $url = null;
        Mail::assertQueued(DownloadMail::class, function ($m) use (&$url) {
            $url = $m->links[0]['url'];

            return true;
        });
        auth()->logout();
        $path = parse_url($url, PHP_URL_PATH);
        $this->get($path)->assertOk()->assertSee('a.pdf');
        Download::query()->update(['count' => 5]);
        $this->get($path)->assertSee('expired');
        $this->get('/d/wrong')->assertNotFound();
        $this->actingAs($this->owner);
        $this->move($order, 'refunded');
        $this->assertNotNull(Download::first()->revoked_at);
    }

    public function test_roles_and_business_isolation(): void
    {
        $p = $this->product();
        $this->order($p->id, 1);
        $order = Order::first();

        $other = $this->user('other@example.com');
        $this->actingAs($other);
        $this->get("/app/orders/{$order->id}")->assertNotFound();
        $this->get("/app/customers/{$this->customer->id}")->assertNotFound();
        $this->post("/app/inventory/{$p->id}", ['change' => 1, 'reason' => 'received'])->assertNotFound();
        $this->order($p->id, 1)->assertNotFound();
        $this->assertStringNotContainsString($order->reference, $this->get('/app/orders-export')->streamedContent());

        $viewer = $this->user('viewer@example.com');
        BusinessMember::create(['business_id' => $this->owner->business()->id, 'user_id' => $viewer->id, 'role' => 'viewer']);
        $this->actingAs($viewer);
        $this->get('/app/orders')->assertOk();
        $this->order($p->id, 1)->assertForbidden();
        $this->post("/app/inventory/{$p->id}", ['change' => 1, 'reason' => 'received'])->assertForbidden();
        $this->post('/app/discounts', [])->assertForbidden();
        $this->get('/app/customers-export')->assertForbidden();
    }

    public function test_every_commerce_screen_opens(): void
    {
        $p = $this->product(['variants' => [['id' => 'v', 'name' => 'Red', 'price_minor' => null, 'stock' => null]]]);
        $d = $this->product(['name' => 'Ebook', 'type' => 'digital', 'stock' => null]);
        $this->order($p->id.'|v', 1);
        $this->post('/app/discounts', ['code' => 'A', 'type' => 'fixed', 'value' => '1.50'])->assertSessionHasNoErrors();
        $o = Order::first();
        foreach (['/app', '/app/products', '/app/products/create', "/app/products/{$p->id}/edit", "/app/products/{$d->id}/files", '/app/inventory', '/app/orders', '/app/orders/create', "/app/orders/{$o->id}", "/app/orders/{$o->id}/edit", '/app/customers', "/app/customers/{$this->customer->id}", '/app/discounts', '/app/business'] as $url) {
            $this->get($url)->assertOk();
        }
        foreach (['/app/products-export', '/app/orders-export?status=pending_payment', '/app/customers-export'] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_tax_input_and_customer_deletion(): void
    {
        $this->put('/app/business', ['name' => 'Shop', 'tax_rates' => "ng=7.5\n*=0"])->assertSessionHasNoErrors();
        $this->put('/app/business', ['name' => 'Shop', 'tax_rates' => 'Nigeria 7'])->assertSessionHasErrors('tax_rates');
        $this->order($this->product()->id, 1);
        $this->delete("/app/customers/{$this->customer->id}");
        $this->assertNull($this->customer->fresh()->email);
        $this->assertSame(1, Order::count());
    }
}
