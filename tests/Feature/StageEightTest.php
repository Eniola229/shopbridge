<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Customer;
use App\Models\Discount;
use App\Models\Order;
use App\Models\Plan;
use App\Models\User;
use App\Services\Growth\Automations;
use App\Services\Growth\Campaigns;
use App\Services\Growth\Newsletters;
use App\Services\Notify\Notifier;
use App\Services\Notify\WebPush;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Tests\TestCase;

class StageEightTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        config(['services.bachs.secret_key' => null, 'services.bachs.key' => null]);
    }

    private function user(): User
    {
        $u = User::forceCreate(['name' => 'Owner', 'email' => Str::random(8).'@example.com', 'password' => 'Secret12345x', 'email_verified_at' => now()]);
        $u->business();

        return $u;
    }

    private function customer(User $u, array $more = []): Customer
    {
        $c = new Customer(['name' => 'Ada Obi', 'email' => Str::random(8).'@example.com']);
        $c->forceFill(['business_id' => $u->business()->id] + $more)->save();

        return $c;
    }

    private function onPlan(User $u, int $n): void
    {
        DB::table('businesses')->where('id', $u->business()->id)->update(['plan_id' => Plan::where('slug', 'plan-'.$n)->value('id')]);
    }

    public function test_pages_render(): void
    {
        $u = $this->user();
        $c = $this->customer($u);
        foreach (['app.growth.index', 'app.manager.index', 'app.notifications.index', 'app.customers.index'] as $r) {
            $this->actingAs($u)->get(route($r))->assertOk();
        }
        $this->actingAs($u)->get(route('app.customers.show', $c))->assertOk();
        foreach (['help', 'blog', 'careers', 'blog.rss', 'sitemap'] as $r) {
            $this->get(route($r))->assertOk();
        }
        $this->get(route('help.article', 'getting-started'))->assertOk()->assertSee('Set up your shop');
    }

    public function test_admin_pages_render_and_are_gated(): void
    {
        $admin = Admin::forceCreate(['name' => 'Boss', 'email' => 'boss@example.com', 'password' => 'Secret12345x', 'role_id' => \App\Models\Role::where('slug', 'super-admin')->value('id'), 'two_factor_confirmed_at' => now()]);
        foreach (['admin.content.index', 'admin.content.create', 'admin.newsletters.index', 'admin.newsletters.create', 'admin.notices.index'] as $r) {
            $this->actingAs($admin, 'admin')->get(route($r))->assertOk();
        }
        $this->actingAs($admin, 'admin')->get(route('admin.content.index', ['type' => 'job']))->assertOk();
        $finance = Admin::forceCreate(['name' => 'Fin', 'email' => 'fin@example.com', 'password' => 'Secret12345x', 'role_id' => \App\Models\Role::where('slug', 'finance')->value('id'), 'two_factor_confirmed_at' => now()]);
        $this->actingAs($finance, 'admin')->get(route('admin.newsletters.index'))->assertForbidden();
    }

    public function test_plan_blocks_growth_actions(): void
    {
        $u = $this->user();
        $this->onPlan($u, 1); // automation is off on the first plan
        $this->actingAs($u)->post(route('app.growth.automation', 'abandoned'), ['enabled' => 1, 'message' => 'Hi'])->assertSessionHasErrors('growth');
        $this->assertDatabaseCount('automations', 0);
        $this->onPlan($u, 2);
        $this->actingAs($u)->post(route('app.growth.automation', 'abandoned'), ['enabled' => 1, 'wait' => 1, 'message' => 'Hi {name} {link}'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('automations', ['key' => 'abandoned', 'enabled' => 1]);
    }

    public function test_abandoned_checkout_is_sent_once(): void
    {
        config(['mail.default' => 'array']);
        $u = $this->user();
        $c = $this->customer($u);
        $o = new Order(['customer_id' => $c->id, 'reference' => 'SB-TEST1', 'status' => 'pending_payment', 'currency' => 'USD', 'total_minor' => 500]);
        $o->forceFill(['business_id' => $u->business()->id, 'created_at' => now()->subHours(5)])->save();
        DB::table('automations')->insert(['id' => (string) Str::uuid(), 'business_id' => $u->business()->id, 'key' => 'abandoned', 'enabled' => true]);
        $this->assertSame(1, app(Automations::class)->run());
        $this->assertSame(0, app(Automations::class)->run());
    }

    public function test_campaign_reaches_only_people_who_agreed(): void
    {
        config(['mail.default' => 'array']);
        $u = $this->user();
        $this->customer($u, ['marketing_consent_at' => now()]);
        $this->customer($u);
        $this->customer($u, ['marketing_consent_at' => now(), 'marketing_opt_out_at' => now()]);
        $this->customer($this->user(), ['marketing_consent_at' => now()]); // another shop
        $this->actingAs($u)->post(route('app.growth.campaign'), ['name' => 'Sale', 'channel' => 'email', 'segment' => 'all', 'body' => 'Hi {name}'])->assertSessionHasNoErrors();
        auth()->logout();
        $this->assertSame(1, app(Campaigns::class)->run());
        $this->assertSame(3, DB::table('campaign_recipients')->count());
        $this->assertDatabaseHas('campaigns', ['status' => 'sent']);
    }

    public function test_paid_orders_earn_a_reward_code(): void
    {
        config(['mail.default' => 'array']);
        $u = $this->user();
        $c = $this->customer($u);
        DB::table('automations')->insert(['id' => (string) Str::uuid(), 'business_id' => $u->business()->id, 'key' => 'loyalty', 'enabled' => true, 'config' => '{"orders":2,"reward":15,"friend":5}']);
        foreach (['A', 'B'] as $ref) {
            $o = new Order(['customer_id' => $c->id, 'reference' => 'SB-'.$ref, 'status' => 'pending_payment', 'currency' => 'USD', 'total_minor' => 500]);
            $o->forceFill(['business_id' => $u->business()->id])->save();
            $o->update(['status' => 'paid']);
            $o->update(['status' => 'processing']);
        }
        $this->assertSame(1, Discount::withoutGlobalScope('business')->where('value', 15)->count());
    }

    public function test_unsubscribe_needs_a_signature_and_a_post(): void
    {
        $u = $this->user();
        $url = URL::signedRoute('unsubscribe.user', ['id' => $u->id]);
        $this->get($url)->assertOk();
        $this->assertTrue($u->fresh()->marketing_opt_in);
        $this->post($url)->assertOk();
        $this->assertFalse($u->fresh()->marketing_opt_in);
        $this->post('/unsubscribe/user/'.$u->id)->assertForbidden();
    }

    public function test_newsletter_sends_to_opted_in_users_only(): void
    {
        config(['mail.default' => 'array']);
        $this->user();
        $this->user()->update(['marketing_opt_in' => false]);
        DB::table('newsletters')->insert(['id' => (string) Str::uuid(), 'subject' => 'News', 'blocks' => '[{"type":"text","text":"Hi {name}"}]', 'status' => 'scheduled', 'scheduled_at' => now()->subMinute(), 'show_in_blog' => true, 'created_at' => now()]);
        $this->assertSame(1, app(Newsletters::class)->run());
        $this->assertSame(0, app(Newsletters::class)->run());
        $this->assertDatabaseHas('contents', ['type' => 'post', 'title' => 'News']);
    }

    public function test_reminders_respect_frequency(): void
    {
        $u = $this->user();
        $this->travelTo(now()->setTime(12, 0));
        $this->assertNotNull(app(Notifier::class)->remind($u));
        $this->assertNull(app(Notifier::class)->remind($u));
        $this->travelTo(now()->setTime(23, 0)->addDays(2));
        $this->assertNull(app(Notifier::class)->remind($u));
    }

    public function test_notices_are_private(): void
    {
        $a = $this->user();
        app(Notifier::class)->send($a, 'order', 'Title', 'Body', '/app');
        $id = DB::table('app_notifications')->value('id');
        $this->actingAs($this->user())->get(route('app.notifications.open', $id))->assertNotFound();
        $this->actingAs($a)->get(route('app.notifications.open', $id))->assertRedirect('/app');
    }

    public function test_push_addresses_are_limited_and_token_verifies(): void
    {
        $this->assertTrue(WebPush::allowed('https://fcm.googleapis.com/fcm/send/abc'));
        $this->assertFalse(WebPush::allowed('https://169.254.169.254/latest'));
        $this->assertFalse(WebPush::allowed('https://evilfcm.googleapis.com.attacker.test/x'));
        $k = WebPush::keys();
        config(['services.vapid.private' => $k['private']]);
        [$h, $p, $s] = explode('.', app(WebPush::class)->token('https://fcm.googleapis.com'));
        $raw = base64_decode(strtr($s, '-_', '+/'));
        $int = function (string $n) {
            $n = ltrim($n, "\0");
            $n = ord($n[0]) > 127 ? "\0".$n : $n;

            return "\x02".chr(strlen($n)).$n;
        };
        $seq = $int(substr($raw, 0, 32)).$int(substr($raw, 32));
        $public = openssl_pkey_get_details(openssl_pkey_get_private(base64_decode($k['private'])))['key'];
        $this->assertSame(1, openssl_verify($h.'.'.$p, "\x30".chr(strlen($seq)).$seq, $public, OPENSSL_ALGO_SHA256));
    }

    public function test_manager_discount_needs_confirmation(): void
    {
        $this->app->bind(\App\Contracts\AiProvider::class, fn () => new class implements \App\Contracts\AiProvider
        {
            public function configured(): bool { return true; }

            public function identify(array $input, array $categories): array { return []; }

            public function complete(string $system, string $message, string $task = 'setup_assistant'): string
            {
                return '{"answer":"Shall I?","action":{"type":"discount","code":"save10","percent":10}}';
            }

            public function test(): ?string { return null; }
        });
        $u = $this->user();
        $this->actingAs($u)->post(route('app.manager.ask'), ['question' => 'Make a discount'])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('discounts', 0);
        $id = DB::table('manager_messages')->where('action_state', 'pending')->value('id');
        $this->actingAs($u)->post(route('app.manager.decide', [$id, 'confirm']));
        $this->assertDatabaseHas('discounts', ['code' => 'SAVE10', 'value' => 10]);
    }

    public function test_new_order_notice_campaign_picks_and_support_reply(): void
    {
        config(['mail.default' => 'array']);
        $u = $this->user();
        $c = $this->customer($u, ['marketing_consent_at' => now()]);
        $o = new Order(['customer_id' => $c->id, 'reference' => 'SB-N', 'status' => 'pending_payment', 'currency' => 'USD', 'total_minor' => 100]);
        $o->forceFill(['business_id' => $u->business()->id])->save();
        $this->assertDatabaseHas('app_notifications', ['type' => 'order', 'user_id' => $u->id]);
        $this->actingAs($u)->post(route('app.growth.campaign'), ['name' => 'Picks', 'channel' => 'email', 'segment' => 'never', 'body' => 'Try {picks}'])->assertSessionHasNoErrors();
        auth()->logout();
        $this->assertSame(1, app(Campaigns::class)->run());
        $ticket = \App\Models\SupportTicket::forceCreate(['user_id' => $u->id] + $this->ticketColumns());
        \App\Models\SupportMessage::create(['ticket_id' => $ticket->id, 'sender' => 'agent', 'name' => 'Sam', 'body' => 'Hello']);
        $this->assertDatabaseHas('app_notifications', ['type' => 'support']);
    }

    private function ticketColumns(): array
    {
        return ['subject' => 'Help me'];
    }

    public function test_public_content_is_safe_and_scheduled_posts_stay_hidden(): void
    {
        $row = fn (string $slug, $when) => ['id' => (string) Str::uuid(), 'type' => 'post', 'slug' => $slug, 'title' => $slug, 'body' => '<script>alert(1)</script> [x](javascript:alert(1))', 'status' => 'published', 'published_at' => $when];
        DB::table('contents')->insert([$row('now', now()->subMinute()), $row('later', now()->addDay())]);
        $this->get(route('blog.post', 'now'))->assertOk()->assertDontSee('<script>alert(1)', false)->assertDontSee('javascript:alert', false);
        $this->get(route('blog.post', 'later'))->assertNotFound();
        DB::table('contents')->insert(['id' => (string) Str::uuid(), 'type' => 'job', 'slug' => 'dev', 'title' => 'Developer', 'body' => 'Build things', 'status' => 'published', 'published_at' => now()->subMinute()]);
        $this->get(route('careers.job', 'dev'))->assertOk()->assertSee('JobPosting');
    }

    public function test_brevo_receives_the_unsubscribe_headers(): void
    {
        config(['mail.default' => 'brevo_api', 'services.brevo.key' => 'test']);
        \Illuminate\Support\Facades\Http::fake(['api.brevo.com/*' => \Illuminate\Support\Facades\Http::response(['messageId' => '<a@b>'], 201)]);
        Mail::to('x@example.com')->send(new \App\Mail\MarketingMail('Shop', 'Hi', 'Text', 'https://example.com/u?signature=1'));
        \Illuminate\Support\Facades\Http::assertSent(fn ($r) => str_contains($r['headers']['List-Unsubscribe'] ?? '', 'https://example.com/u')
            && ($r['headers']['List-Unsubscribe-Post'] ?? '') === 'List-Unsubscribe=One-Click');
    }
}
