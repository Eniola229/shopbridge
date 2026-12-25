<?php

namespace Tests\Feature;

use App\Mail\{AccountStatusMail, DownloadMail};
use App\Models\{Admin, Customer, Download, Order, Product, ProductFile, User};
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class StageThreeUpdateTest extends TestCase
{
    use RefreshDatabase;

    private function seller(string $email = 'ada@example.com'): User
    {
        return User::forceCreate(['name' => 'Ada', 'email' => $email, 'password' => 'Secret12345', 'email_verified_at' => now()]);
    }

    public function test_download_history_reset_resend_and_isolation(): void
    {
        Mail::fake();
        $this->withoutVite();
        $user = $this->seller();
        $this->actingAs($user);
        $p = Product::create(['name' => 'Ebook', 'status' => 'active', 'type' => 'digital', 'price_minor' => 500, 'currency' => $user->business()->currency]);
        ProductFile::forceCreate(['business_id' => $user->business()->id, 'product_id' => $p->id, 'r2_key' => 'k', 'name' => 'book.pdf', 'size' => 1, 'verified_at' => now()]);
        $c = Customer::create(['name' => 'Bo', 'email' => 'bo@example.com']);
        $this->post('/app/orders', ['customer_id' => $c->id, 'items' => [['choice' => $p->id, 'quantity' => 1]]])->assertSessionHasNoErrors();
        $this->post('/app/orders/'.Order::first()->id.'/status', ['status' => 'paid']);
        $d = Download::firstOrFail();
        $d->update(['count' => 5]);

        $this->get("/app/customers/$c->id/downloads")->assertOk()->assertSee('Ebook')->assertSee(Order::first()->reference);
        $this->post("/app/downloads/$d->id/resend")->assertSessionHas('error');
        $this->post("/app/downloads/$d->id/reset")->assertSessionHas('status');
        $this->assertSame(0, (int) $d->fresh()->count);
        $old = $d->fresh()->token_hash;
        $this->post("/app/downloads/$d->id/resend")->assertSessionHas('status');
        $this->assertNotSame($old, $d->fresh()->token_hash);
        Mail::assertQueued(DownloadMail::class, 2);

        $this->actingAs($this->seller('eve@example.com'));
        $this->get("/app/customers/$c->id/downloads")->assertNotFound();
        $this->post("/app/downloads/$d->id/reset")->assertNotFound();

        $this->actingAs($user);
        $this->post('/app/orders/'.Order::withoutGlobalScopes()->first()->id.'/status', ['status' => 'cancelled']);
        $this->post("/app/downloads/$d->id/reset")->assertStatus(422);
    }

    public function test_suspension_and_reactivation_emails(): void
    {
        Mail::fake();
        $user = $this->seller();
        $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class);
        $admin = Admin::forceCreate(['role_id' => \App\Models\Role::where('name', 'Super Admin')->value('id'), 'name' => 'Root', 'email' => 'root@example.com', 'password' => 'Secret12345']);
        $this->actingAs($admin, 'admin');
        $this->mock(\App\Http\Middleware\AdminAccess::class, fn ($m) => $m->shouldReceive('handle')->andReturnUsing(fn ($r, $next) => $next($r)));
        \Illuminate\Support\Facades\Gate::before(fn () => true);

        $this->post("/admin/users/$user->id/suspend", ['reason' => 'Chargeback abuse'])->assertSessionHasNoErrors();
        Mail::assertQueued(AccountStatusMail::class, fn ($m) => $m->suspended && $m->reason === 'Chargeback abuse' && $m->hasTo($user->email));
        $this->assertStringContainsString('Chargeback abuse', (new AccountStatusMail('Ada', true, '1 January 2027', 'Chargeback abuse'))->render());
        $this->post("/admin/users/$user->id/reactivate");
        $this->post("/admin/users/$user->id/reactivate");
        Mail::assertQueued(AccountStatusMail::class, 2);
    }

    public function test_editing_an_order_keeps_a_line_whose_product_was_unpublished(): void
    {
        Mail::fake();
        $this->withoutVite();
        $user = $this->seller();
        $this->actingAs($user);
        $p = Product::create(['name' => 'Retired mug', 'status' => 'active', 'type' => 'physical', 'price_minor' => 500, 'currency' => $user->business()->currency, 'stock' => 3]);
        $c = Customer::create(['name' => 'Bo']);
        $this->post('/app/orders', ['customer_id' => $c->id, 'items' => [['choice' => $p->id, 'quantity' => 1]]]);
        $p->update(['status' => 'draft']);
        $this->get('/app/orders/'.Order::first()->id.'/edit')->assertOk()->assertSee('Retired mug');
    }
}
