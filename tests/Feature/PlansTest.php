<?php

namespace Tests\Feature;

use App\Mail\PlanChangedMail;
use App\Models\{Admin, Plan, Product, Role, User};
use App\Services\ExchangeRates;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Http, Mail};
use Tests\TestCase;

class PlansTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->withoutVite();
        $this->seed();
    }

    public function test_admin_edits_plans_assigns_one_and_the_limit_holds(): void
    {
        $user = User::forceCreate(['name' => 'Ada', 'email' => 'ada@example.com', 'password' => 'Secret12345', 'email_verified_at' => now()]);
        $user->business();
        $this->actingAs(Admin::forceCreate(['role_id' => Role::where('name', 'Super Admin')->value('id'), 'name' => 'Root', 'email' => 'r@example.com', 'password' => 'Secret12345']), 'admin');
        $this->withoutMiddleware(\App\Http\Middleware\AdminAccess::class);
        $plan = Plan::orderBy('sort')->first();

        $this->get('/admin/plans')->assertOk()->assertSee('Plan 1');
        $this->get('/admin/plans/create')->assertOk();
        $this->put("/admin/plans/$plan->id", ['name' => 'Starter', 'sort' => 1, 'price' => 12, 'yearly_discount' => 25, 'trial_days' => 7, 'active' => 1, 'items' => "One\nTwo"])->assertSessionHasNoErrors();
        $on = DB::table('plan_features')->where('plan_id', $plan->id)->where('enabled', true)->pluck('feature_key')->mapWithKeys(fn ($k) => [$k => 1])->all();
        $this->get('/admin/features')->assertOk()->assertSee('Video seconds a month');
        $this->put("/admin/features/plans/$plan->id", ['on' => $on, 'quota' => ['products' => 1, 'team_members' => 1]])->assertSessionHasNoErrors();
        $this->post("/admin/users/$user->id/plan", ['plan_id' => $plan->id])->assertSessionHas('status');
        Mail::assertQueued(PlanChangedMail::class, fn ($m) => $m->plan === 'Starter' && $m->limits['Products'] === '1 products');
        $this->assertStringContainsString('Starter', (new PlanChangedMail('Ada', 'Starter', 'today', ['Products' => '1 products']))->render());
        $this->delete("/admin/plans/$plan->id");
        $this->assertFalse($plan->fresh()->active);

        auth('admin')->logout();
        $this->app['auth']->shouldUse('web');
        $this->actingAs($user);
        $send = ['name' => 'Gift', 'price' => 5, 'status' => 'active', 'type' => 'physical'];
        $this->post('/app/products', $send)->assertSessionHasNoErrors();
        $this->post('/app/products', ['name' => 'Second'] + $send)->assertSessionHasErrors('name');
        $this->assertSame(1, Product::count());
    }

    public function test_pricing_converts_and_old_rates_survive_a_failure(): void
    {
        Http::fakeSequence()->push(['result' => 'success', 'rates' => ['NGN' => 1500]])->push([], 500);
        $this->artisan('shopbridge:exchange-rates')->assertSuccessful();
        $this->artisan('shopbridge:exchange-rates')->assertFailed();
        $this->assertSame(1500.0, app(ExchangeRates::class)->all()['NGN']);
        $this->get('/pricing?currency=NGN')->assertOk()->assertSee('NGN 15,000')->assertSee('$10')->assertSee('Rates By Exchange Rate API');
        $this->get('/pricing?currency=XXX')->assertOk()->assertDontSee('about XXX');
        Http::assertSentCount(2); // pages never call the service
        $this->get('/')->assertOk();
    }
}
