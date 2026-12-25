<?php

namespace Tests\Feature;

use App\Models\{Customer, Order, Product, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class OrdersTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_order_screen_and_action(): void
    {
        Mail::fake();
        $this->withoutVite();
        $user = User::forceCreate(['name' => 'Ada', 'email' => 'ada@example.com', 'password' => 'Secret12345', 'email_verified_at' => now()]);
        $this->actingAs($user);
        $p = Product::create(['name' => 'Mug', 'slug' => 'mug', 'status' => 'active', 'type' => 'physical', 'price_minor' => 1000, 'currency' => $user->business()->currency, 'stock' => 5, 'low_stock' => 1]);
        $c = Customer::create(['name' => 'Bo', 'email' => 'bo@example.com']);

        $this->get('/app/orders')->assertOk();
        $this->get('/app/orders/create')->assertOk();
        $this->post('/app/orders', ['customer_id' => $c->id, 'notify' => 1, 'items' => [['choice' => $p->id, 'quantity' => 2]]])->assertSessionHasNoErrors()->assertRedirect();
        $o = Order::firstOrFail();
        $this->assertSame(3, $p->fresh()->stock);
        $this->get("/app/orders/$o->id")->assertOk();
        $this->get("/app/orders/$o->id/edit")->assertOk();
        $this->put("/app/orders/$o->id", ['items' => [['choice' => $p->id, 'quantity' => 4]]])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(1, $p->fresh()->stock);
        $this->get('/app/orders?q=Bo&status=pending_payment&from=2020-01-01')->assertOk()->assertSee($o->reference);
        $this->get('/app/orders-export')->assertOk()->streamedContent();
        $this->post("/app/orders/$o->id/note", ['note' => 'x'])->assertRedirect();
        foreach (['paid', 'processing', 'ready_for_shipment', 'shipped', 'delivered', 'refunded'] as $s) {
            $this->post("/app/orders/$o->id/status", ['status' => $s, 'notify' => 1])->assertSessionHasNoErrors()->assertRedirect();
        }
        $this->get("/app/orders/$o->id")->assertOk();
        $this->get('/app')->assertOk();
        $this->get("/app/customers/$c->id")->assertOk();
    }
}
