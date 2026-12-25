<?php

namespace Tests\Feature;

use App\Models\{Customer, Discount, Order, Product, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class DeliveryTest extends TestCase
{
    use RefreshDatabase;

    public function test_zones_free_delivery_and_tax(): void
    {
        Mail::fake();
        $this->withoutVite();
        $user = User::forceCreate(['name' => 'Ada', 'email' => 'ada@example.com', 'password' => 'Secret12345', 'email_verified_at' => now()]);
        $this->actingAs($user);
        $this->put('/app/business', ['name' => 'Shop', 'tax_rates' => 'NG=10', 'delivery_zones' => "Lagos | NG | 15 | 200\nAbroad | * | 50", 'tax_shipping' => 1])->assertSessionHasNoErrors();
        $p = Product::create(['name' => 'Mug', 'status' => 'active', 'type' => 'physical', 'price_minor' => 10000, 'currency' => $user->business()->currency, 'stock' => 20]);
        $c = Customer::create(['name' => 'Bo', 'country' => 'NG']);
        $make = function (array $more = [], int $qty = 1) use ($p, $c) {
            $this->post('/app/orders', $more + ['customer_id' => $c->id, 'items' => [['choice' => $p->id, 'quantity' => $qty]]])->assertSessionHasNoErrors();
            $o = Order::orderByDesc('id')->firstOrFail();

            return [(int) $o->shipping_minor, (int) $o->tax_minor, (int) $o->total_minor];
        };
        $this->assertSame([1500, 1150, 12650], $make());
        $this->assertSame([0, 2000, 22000], $make([], 2));
        Discount::create(['code' => 'SHIP', 'type' => 'shipping', 'value' => 0, 'min_minor' => 0, 'active' => true]);
        $this->assertSame([0, 1000, 11000], $make(['discount_code' => 'ship']));
        $this->assertSame([0, 1000, 11000], $make(['delivery_zone' => 'none']));
        $this->get('/app/business')->assertOk()->assertSee('Lagos | NG | 15 | 200');
        $this->get('/app/orders/'.Order::orderByDesc('id')->value('id').'/edit')->assertOk();
    }
}
