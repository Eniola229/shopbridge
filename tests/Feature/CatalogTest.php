<?php

namespace Tests\Feature;

use App\Contracts\AiProvider;
use App\Models\{Admin, BookableItem, Booking, Customer, Order, Product, Role, Setting, User};
use App\Services\{AvailabilityChecker, PlanLimits, SafeFetcher};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Http, Mail};
use Tests\TestCase;

class CatalogTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->withoutVite();
        $this->user = $this->seller('ada@example.com');
        $this->actingAs($this->user);
    }

    private function seller(string $email): User
    {
        return User::forceCreate(['name' => 'Ada', 'email' => $email, 'password' => 'Secret12345', 'email_verified_at' => now()]);
    }

    private function product(string $name, ?int $stock, array $more = []): Product
    {
        return Product::create($more + ['name' => $name, 'status' => 'active', 'type' => 'physical', 'price_minor' => 1000, 'currency' => $this->user->business()->currency, 'stock' => $stock]);
    }

    private function bundle(array $parts): Product
    {
        $this->post('/app/bundles', ['name' => 'Gift set', 'price' => 25, 'status' => 'active', 'parts' => $parts])->assertSessionHasNoErrors()->assertRedirect();

        return Product::where('type', 'bundle')->firstOrFail();
    }

    public function test_bundle_stock_goes_down_and_comes_back_exactly(): void
    {
        $mug = $this->product('Mug', 10);
        $tee = $this->product('Tee', null, ['variants' => [['id' => 'm', 'name' => 'M', 'price_minor' => null, 'stock' => 3]]]);
        $set = $this->bundle([['choice' => $mug->id, 'quantity' => 2], ['choice' => $tee->id.'|m', 'quantity' => 1]]);
        $this->assertSame(3, $set->availableStock());
        $c = Customer::create(['name' => 'Bo']);

        // The same product alone and inside the bundle on one order.
        $this->post('/app/orders', ['customer_id' => $c->id, 'items' => [['choice' => $set->id, 'quantity' => 2], ['choice' => $mug->id, 'quantity' => 1]]])->assertSessionHasNoErrors();
        $this->assertSame(5, $mug->fresh()->stock);
        $this->assertSame(1, $tee->fresh()->variants[0]['stock']);
        $order = Order::firstOrFail();
        $this->assertSame(6000, (int) $order->total_minor);
        $this->get("/app/orders/$order->id")->assertOk()->assertSee('4 x Mug');
        $this->get("/app/orders/$order->id/edit")->assertOk();

        $this->post('/app/orders', ['customer_id' => $c->id, 'items' => [['choice' => $set->id, 'quantity' => 2]]])->assertSessionHasErrors('items');
        $this->assertSame(5, $mug->fresh()->stock);

        // Changing the bundle afterwards must not change what a cancellation gives back.
        $set->bundleItems()->where('product_id', $mug->id)->update(['quantity' => 5]);
        $this->post("/app/orders/$order->id/status", ['status' => 'cancelled']);
        $this->assertSame(10, $mug->fresh()->stock);
        $this->assertSame(3, $tee->fresh()->variants[0]['stock']);
    }

    public function test_bundle_pages_rules_and_related_products(): void
    {
        $mug = $this->product('Mug', 10);
        $cup = $this->product('Cup', 10);
        $set = $this->bundle([['choice' => $mug->id, 'quantity' => 1], ['choice' => $cup->id, 'quantity' => 1]]);
        $this->get('/app/bundles/create')->assertOk();
        $this->get("/app/bundles/$set->id/edit")->assertOk();
        $this->get("/app/products/$set->id/edit")->assertRedirect("/app/bundles/$set->id/edit");
        $this->delete("/app/products/$mug->id")->assertSessionHas('error');
        $this->assertNotSoftDeleted($mug);
        $this->post('/app/inventory/'.$set->id, ['change' => 1, 'reason' => 'received'])->assertStatus(422);
        $this->get('/app/inventory')->assertOk()->assertDontSee('Gift set');

        $this->actingAs($eve = $this->seller('eve@example.com'));
        $theirs = Product::create(['name' => 'Secret', 'status' => 'active', 'type' => 'physical', 'price_minor' => 1, 'currency' => 'USD']);
        $this->get("/app/products/$mug->id/related")->assertNotFound();

        $this->actingAs($this->user);
        $this->get("/app/products/$mug->id/related")->assertOk()->assertDontSee('Secret');
        $this->put("/app/products/$mug->id/related", ['related' => [$cup->id, $theirs->id, $mug->id]])->assertRedirect();
        $this->assertSame([$cup->id], DB::table('product_relations')->pluck('related_id')->all());
        $this->get('/app/products')->assertOk()->assertSee('Goes with: Cup');
    }

    private function room(array $more = []): BookableItem
    {
        $weekly = [];
        foreach (range(0, 6) as $d) {
            $weekly[$d] = ['on' => 1, 'starts' => '14:00', 'ends' => '18:00'];
        }
        $this->post('/app/bookable', $more + ['name' => 'Sea view room', 'type' => 'room', 'category' => 'Rooms', 'price' => 100, 'deposit' => 20, 'capacity' => 2, 'duration_minutes' => 60, 'timezone' => 'Africa/Lagos', 'status' => 'active', 'weekly' => $weekly])
            ->assertSessionHasNoErrors()->assertRedirect();

        return BookableItem::latest()->firstOrFail();
    }

    public function test_bookings_never_exceed_capacity_and_store_utc(): void
    {
        $this->travelTo('2027-01-04 08:00:00');
        $room = $this->room();
        $this->get('/app/bookable')->assertOk();
        $this->get('/app/bookable/create')->assertOk();
        $this->get("/app/bookable/$room->id/edit")->assertOk();
        $book = fn (string $date, int $qty = 1, int $nights = 1) => $this->post('/app/bookings', ['bookable_item_id' => $room->id, 'customer_name' => 'Bo', 'date' => $date, 'time' => '14:00', 'quantity' => $qty, 'units' => $nights]);

        $book('2027-01-10', 1, 3)->assertSessionHasNoErrors();
        $first = Booking::firstOrFail();
        $this->assertSame('13:00', $first->starts_at->format('H:i'));
        $this->assertSame([30000, 2000], [(int) $first->amount_minor, (int) $first->deposit_minor]);
        $book('2027-01-11')->assertSessionHasNoErrors();
        $book('2027-01-11')->assertSessionHasErrors('quantity');
        $book('2027-01-13')->assertSessionHasNoErrors(); // check-out day of the first
        $book('2027-01-01')->assertSessionHasErrors();

        $this->post("/app/bookings/$first->id/status", ['status' => 'completed'])->assertSessionHasErrors('status');
        $this->post("/app/bookings/$first->id/status", ['status' => 'cancelled']);
        $book('2027-01-11')->assertSessionHasNoErrors();

        $this->get('/app/bookings?q=Bo&status=pending&from=2027-01-01')->assertOk()->assertSee('Sea view room');
        $this->get('/app/bookings-calendar?month=2027-01')->assertOk()->assertSee('Sea view room');
        $this->assertStringContainsString('Africa/Lagos', $this->get('/app/bookings-export')->assertOk()->streamedContent());
        $this->delete("/app/bookable/$room->id")->assertSessionHas('error');

        config(['shopbridge.limits.bookable_items' => 1]);
        $this->post('/app/bookable', ['name' => 'Two', 'type' => 'event', 'capacity' => 1, 'duration_minutes' => 60, 'timezone' => 'UTC', 'status' => 'active', 'weekly' => [1 => ['on' => 1, 'starts' => '09:00', 'ends' => '10:00']]])->assertSessionHasErrors('name');

        $this->actingAs($this->seller('eve@example.com'));
        $this->post("/app/bookings/$first->id/status", ['status' => 'confirmed'])->assertNotFound();
    }

    private function ai(array $reply): void
    {
        $this->app->instance(AiProvider::class, new class($reply) implements AiProvider {
            public function __construct(private array $reply) {}
            public function configured(): bool { return true; }
            public function identify(array $input, array $categories): array { return $this->reply; }
            public function test(): ?string { return null; }
        });
    }

    public function test_availability_answers_only_from_records_and_asks_when_unsure(): void
    {
        $this->product('Blue ceramic mug', 4, ['category' => 'Kitchen']);
        $this->product('Red ceramic mug', 0, ['category' => 'Kitchen']);
        $this->ai(['kind' => 'product', 'category' => 'Kitchen', 'keywords' => ['blue', 'ceramic', 'mug'], 'confidence' => 0.9]);
        $r = app(AvailabilityChecker::class)->check(['text' => 'x']);
        $this->assertTrue($r['sure']);
        $this->assertStringContainsString('4 in stock', $r['message']);

        $this->ai(['kind' => 'product', 'category' => 'Kitchen', 'keywords' => ['ceramic', 'mug'], 'confidence' => 0.9]);
        $r = app(AvailabilityChecker::class)->check(['text' => 'x']);
        $this->assertFalse($r['sure']);
        $this->assertCount(2, $r['matches']);

        $this->ai(['kind' => 'unknown', 'category' => null, 'keywords' => ['mug'], 'confidence' => 0.9]);
        $this->assertSame([], app(AvailabilityChecker::class)->check(['text' => 'x'])['matches']);
        $this->get('/app/availability-check')->assertOk();
    }

    public function test_link_fetching_blocks_internal_addresses_and_limit_is_enforced(): void
    {
        foreach (['http://127.0.0.1/', 'http://localhost/', 'http://2130706433/', 'http://169.254.169.254/latest', 'http://10.0.0.5/', 'ftp://example.com/', 'file:///etc/passwd', 'http://user@example.com/', 'http://example.com:8080/'] as $url) {
            try {
                (new SafeFetcher())->fetch($url);
                $this->fail("$url was fetched");
            } catch (\RuntimeException $e) {
                $this->assertNotSame('', $e->getMessage());
            }
        }
        // A public page that redirects inward is stopped at the second hop.
        $redirect = new class extends SafeFetcher {
            protected function resolve(string $host): array { return $host === 'public.test' ? ['93.184.216.34'] : ['127.0.0.1']; }
            protected function request(string $url, string $host, int $port, string $ip): array { return ['status' => 302, 'body' => '', 'type' => '', 'location' => 'http://inside.test/']; }
        };
        $this->expectExceptionMessage('cannot be opened');
        config(['shopbridge.limits.availability_checks' => 1]);
        $limits = app(PlanLimits::class);
        $limits->reserve($this->user->business()->id, 'availability_checks');
        try {
            $limits->reserve($this->user->business()->id, 'availability_checks');
            $this->fail('limit ignored');
        } catch (\Illuminate\Validation\ValidationException) {
        }
        $redirect->fetch('http://public.test/');
    }

    public function test_admin_ai_key_is_encrypted_and_media_filters_work(): void
    {
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        $admin = Admin::forceCreate(['role_id' => Role::where('name', 'Super Admin')->value('id'), 'name' => 'Root', 'email' => 'r@example.com', 'password' => 'Secret12345']);
        $this->actingAs($admin, 'admin');
        $this->withoutMiddleware(\App\Http\Middleware\AdminAccess::class);
        $this->put('/admin/ai', ['key' => 'sk-test-123', 'model' => 'claude-sonnet-5-6'])->assertSessionHasNoErrors();
        $this->assertNotSame('sk-test-123', Setting::get('ai.vision.key'));
        $this->get('/admin/ai')->assertOk()->assertDontSee('sk-test-123');
        Http::fake(['api.anthropic.com/*' => Http::response(['content' => [['type' => 'text', 'text' => '{"kind":"product","category":"kitchen","keywords":["mug"],"confidence":0.8}']]])]);
        $this->assertSame('Kitchen', app(AiProvider::class)->identify(['text' => 'a mug'], ['Kitchen'])['category']);
        Http::assertSent(fn ($r) => $r->hasHeader('x-api-key', 'sk-test-123'));

        Setting::set('media.slots', ['pricing.hero' => 'a.png']);
        $this->get('/admin/media?page=pricing')->assertOk()->assertSee('Pricing picture')->assertDontSee('Help picture');
        $this->get('/admin/media?page=pricing&empty=1')->assertSee('No slots match');
    }

    public function test_marketing_and_sign_in_pages_show_their_pictures(): void
    {
        auth('web')->logout();
        config(['r2.public_url' => 'https://cdn.test']);
        $pages = ['/features' => 'features.hero', '/pricing' => 'pricing.hero', '/help' => 'help.hero', '/contact' => 'contact.hero', '/legal/privacy-policy' => 'legal.hero', '/login' => 'login.side', '/register' => 'register.side', '/forgot-password' => 'password.side'];
        Setting::set('media.slots', array_map(fn ($s) => $s.'.png', array_combine($pages, $pages)));
        foreach ($pages as $url => $slot) {
            $this->get($url)->assertOk()->assertSee("https://cdn.test/$slot.png", false);
        }
    }
}
