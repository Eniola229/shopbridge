<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\Setting;
use App\Models\User;
use App\Services\Ai\AiBlocked;
use App\Services\Ai\Permissions;
use App\Services\Ai\Spend;
use App\Services\PlanLimits;
use Database\Seeders\FeatureSeeder;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AiLimitsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['billing.bachs.secret_key' => null]);
        Http::preventStrayRequests();
        Mail::fake();
        $this->seed([PlanSeeder::class, FeatureSeeder::class]);
    }

    /** A shop on the smallest plan: 20 pictures and 24 video seconds. */
    private function shop(): string
    {
        $id = User::factory()->create()->business()->id;
        DB::table('businesses')->where('id', $id)->update(['plan_id' => Plan::where('slug', 'plan-1')->value('id')]);

        return $id;
    }

    public function test_an_allowance_cannot_be_passed(): void
    {
        $shop = $this->shop();
        $limits = app(PlanLimits::class);
        $limits->take($shop, 'ai_images', 20);

        $this->expectException(AiBlocked::class);
        $limits->take($shop, 'ai_images', 1);
    }

    public function test_a_released_reservation_gives_everything_back(): void
    {
        $shop = $this->shop();
        $spend = app(Spend::class);
        $id = $spend->reserve($shop, 'video_seconds_per_month', 10, 700000);
        $this->assertSame(10, app(PlanLimits::class)->used($shop, 'video_seconds_per_month'));

        $spend->release($id);
        $spend->release($id); // twice changes nothing

        $this->assertSame(0, app(PlanLimits::class)->used($shop, 'video_seconds_per_month'));
        $this->assertSame(0, (int) DB::table('ai_spend')->sum('micros'));
    }

    public function test_the_money_cap_stops_work_and_keeps_the_allowance(): void
    {
        $shop = $this->shop();
        Setting::set('ai.caps', ['platform_month' => 0.5]);

        try {
            app(Spend::class)->reserve($shop, 'video_seconds_per_month', 10, 700000);
            $this->fail('The cap was passed.');
        } catch (AiBlocked) {
        }

        $this->assertSame(0, app(PlanLimits::class)->used($shop, 'video_seconds_per_month'));
    }

    public function test_the_emergency_stop_refuses_everything(): void
    {
        Setting::set('ai.kill', true);

        $this->expectException(AiBlocked::class);
        app(Spend::class)->reserve($this->shop(), null, 0, 1);
    }

    public function test_the_assistant_starts_with_safe_permissions(): void
    {
        $business = \App\Models\Business::findOrFail($this->shop());

        $this->assertFalse(Permissions::settings($business)['agent']);
        $this->assertSame('ask', Permissions::mode($business, 'create_orders'));
        $this->assertSame('off', Permissions::mode($business, 'refunds'));
    }
}
