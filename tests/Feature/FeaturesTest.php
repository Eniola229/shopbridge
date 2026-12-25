<?php

namespace Tests\Feature;

use App\Models\{Admin, Plan, Role, User};
use App\Services\Features;
use Database\Seeders\FeatureSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{DB, Mail};
use Tests\TestCase;

class FeaturesTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_plan_is_seeded_and_pause_override_and_route_checks_work(): void
    {
        Mail::fake();
        $this->withoutVite();
        $this->seed();
        [$one, , $three] = Plan::orderBy('sort')->get()->all();
        $count = count(require resource_path('content/features.php'));
        $this->assertSame($count * 3, DB::table('plan_features')->count());
        $user = User::forceCreate(['name' => 'Ada', 'email' => 'ada@example.com', 'password' => 'Secret12345', 'email_verified_at' => now()]);
        $business = $user->business()->id;
        DB::table('businesses')->where('id', $business)->update(['plan_id' => $one->id]);
        $f = app(Features::class);
        $this->assertSame(24, $f->for('video_seconds_per_month', $business)['limit']);
        $this->assertFalse($f->for('automation', $business)['enabled']);

        // Running the seeder again keeps what the admin changed.
        DB::table('plan_features')->where(['plan_id' => $one->id, 'feature_key' => 'products'])->update(['quota' => 7]);
        (new FeatureSeeder())->run();
        $this->assertSame(7, $f->for('products', $business)['limit']);

        $this->actingAs(Admin::forceCreate(['role_id' => Role::where('name', 'Super Admin')->value('id'), 'name' => 'Root', 'email' => 'r@example.com', 'password' => 'Secret12345']), 'admin');
        $this->withoutMiddleware(\App\Http\Middleware\AdminAccess::class);
        $this->post('/admin/features/bundles/status', ['status' => 'paused', 'message' => 'Back soon'])->assertSessionHasNoErrors();
        $this->assertSame('Back soon', $f->for('bundles', $business)['message']);
        $this->post("/admin/users/$user->id/features", ['feature_key' => 'automation', 'mode' => 'grant', 'reason' => 'Trial for them'])->assertSessionHasNoErrors();
        $this->assertTrue($f->for('automation', $business)['enabled']);
        $this->get("/admin/users/$user->id")->assertOk();

        $this->app['auth']->shouldUse('web');
        $this->actingAs($user);
        $this->from('/app/products')->post('/app/bundles', [])->assertRedirect('/app/products')->assertSessionHas('error', 'Back soon');
        $this->post('/app/team/invite', ['email' => 'b@example.com', 'role' => 'viewer'])->assertSessionHasNoErrors();
        $this->post('/app/team/invite', ['email' => 'c@example.com', 'role' => 'viewer'])->assertSessionHasErrors('email');
        DB::table('businesses')->where('id', $business)->update(['plan_id' => $three->id]);
        $this->assertNull($f->for('channels', $business)['limit']);
    }
}
