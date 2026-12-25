<?php

namespace Tests\Feature;

use App\Models\ChannelConnection;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

class ChannelsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['channels.meta.app_id' => '1', 'channels.meta.app_secret' => 'secret', 'channels.meta.verify_token' => 'verify', 'queue.default' => 'sync', 'billing.bachs.secret_key' => null]);
        Http::preventStrayRequests();
        Mail::fake();
    }

    private function seller(): array
    {
        $user = User::factory()->create();

        return [$user, $user->business()->id];
    }

    private function connect(string $businessId, string $phoneId = '111'): ChannelConnection
    {
        $c = new ChannelConnection(['channel' => 'whatsapp', 'external_id' => $phoneId, 'access_token' => 'token', 'status' => 'active', 'connected_at' => now()]);
        $c->business_id = $businessId;
        $c->save();

        return $c;
    }

    private function inbound(string $id = 'wamid.1', string $phoneId = '111')
    {
        $body = json_encode(['object' => 'whatsapp_business_account', 'entry' => [['changes' => [['field' => 'messages', 'value' => [
            'metadata' => ['phone_number_id' => $phoneId],
            'messages' => [['from' => '2348000000000', 'id' => $id, 'timestamp' => (string) time(), 'type' => 'text', 'text' => ['body' => 'Hello']]],
        ]]]]]]);

        return $this->call('POST', '/webhooks/meta', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, 'secret')], $body);
    }

    private function conversation(): Conversation
    {
        return Conversation::withoutGlobalScopes()->firstOrFail();
    }

    public function test_meta_can_verify_the_callback(): void
    {
        $this->get('/webhooks/meta?hub.mode=subscribe&hub.verify_token=verify&hub.challenge=abc')->assertOk()->assertSee('abc');
        $this->get('/webhooks/meta?hub.mode=subscribe&hub.verify_token=no&hub.challenge=abc')->assertForbidden();
    }

    public function test_unsigned_events_are_refused(): void
    {
        $this->postJson('/webhooks/meta', ['object' => 'page'])->assertStatus(401);
        $this->assertDatabaseCount('webhook_events', 0);
    }

    public function test_a_redelivered_message_is_saved_once(): void
    {
        [, $business] = $this->seller();
        $this->connect($business);
        $this->inbound()->assertOk();
        $this->inbound()->assertOk();

        $this->assertDatabaseCount('messages', 1);
        $this->assertSame(1, $this->conversation()->unread_count);
    }

    public function test_one_business_cannot_read_anothers_chat(): void
    {
        [, $business] = $this->seller();
        $this->connect($business);
        $this->inbound();
        [$other] = $this->seller();

        $this->actingAs($other)->get('/app/inbox/'.$this->conversation()->id.'/messages')->assertNotFound();
        $this->actingAs($other)->getJson('/app/inbox/conversations')->assertOk()->assertJsonCount(0, 'items');
    }

    public function test_a_viewer_cannot_reply(): void
    {
        [, $business] = $this->seller();
        $this->connect($business);
        $this->inbound();
        $viewer = User::factory()->create();
        DB::table('business_members')->insert(['id' => (string) Str::uuid(), 'business_id' => $business, 'user_id' => $viewer->id, 'role' => 'viewer', 'created_at' => now(), 'updated_at' => now()]);

        $this->actingAs($viewer)->postJson('/app/inbox/'.$this->conversation()->id.'/messages', ['text' => 'Hi', 'token' => 'abc'])->assertForbidden();
    }

    public function test_a_reply_is_sent_once_and_takes_over_the_chat(): void
    {
        [$user, $business] = $this->seller();
        $this->connect($business);
        $this->inbound();
        Http::fake(['graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.out']]])]);
        $url = '/app/inbox/'.$this->conversation()->id.'/messages';

        $this->actingAs($user)->postJson($url, ['text' => 'Hi', 'token' => 'abc'])->assertOk();
        $this->actingAs($user)->postJson($url, ['text' => 'Hi', 'token' => 'abc'])->assertOk();

        Http::assertSentCount(1);
        $this->assertSame('human', $this->conversation()->mode);
        $this->assertSame('sent', Message::withoutGlobalScopes()->where('external_id', 'wamid.out')->value('status'));
    }

    public function test_free_text_is_refused_after_24_hours(): void
    {
        [$user, $business] = $this->seller();
        $this->connect($business);
        $this->inbound();
        $this->conversation()->update(['last_inbound_at' => now()->subHours(25)]);

        $this->actingAs($user)->postJson('/app/inbox/'.$this->conversation()->id.'/messages', ['text' => 'Hi', 'token' => 'abc'])->assertStatus(422);
        Http::assertNothingSent();
    }

    public function test_the_plan_limits_connected_channels(): void
    {
        [$user, $business] = $this->seller();
        DB::table('feature_overrides')->insert(['id' => (string) Str::uuid(), 'business_id' => $business, 'feature_key' => 'channels', 'enabled' => true, 'quota' => 0, 'reason' => 'test', 'created_at' => now(), 'updated_at' => now()]);
        Http::fake(['graph.facebook.com/*' => Http::response(['display_phone_number' => '+234', 'verified_name' => 'Shop'])]);

        $this->actingAs($user)->post('/app/channels/whatsapp', ['phone_number_id' => '123456', 'waba_id' => '654321', 'token' => 't'])->assertSessionHas('error');
        $this->assertDatabaseCount('channel_connections', 0);
    }
}
