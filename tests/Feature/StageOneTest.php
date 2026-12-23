<?php

namespace Tests\Feature;

use App\Mail\ConfirmNewEmailMail;
use App\Mail\TeamInvitationMail;
use App\Models\Admin;
use App\Models\BusinessInvitation;
use App\Models\BusinessMember;
use App\Models\LegalDocument;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class StageOneTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        Mail::fake();
    }

    private function user(string $email): User
    {
        return User::create(['name' => 'Test', 'email' => $email, 'password' => 'Password1234', 'email_verified_at' => now()]);
    }

    private function member(User $owner, string $role): User
    {
        $user = $this->user($role.'@example.com');
        BusinessMember::create(['business_id' => $owner->business()->id, 'user_id' => $user->id, 'role' => $role]);

        return $user;
    }

    public function test_registration_records_which_legal_versions_were_accepted(): void
    {
        $this->post('/register', ['name' => 'N', 'email' => 'n@example.com', 'password' => 'Password1234', 'password_confirmation' => 'Password1234', 'terms' => '1'])
            ->assertRedirect('/verify-email');
        $this->assertDatabaseCount('legal_acceptances', 3);
    }

    public function test_an_invited_person_can_join_and_the_link_works_once(): void
    {
        $owner = $this->user('owner@example.com');
        $this->actingAs($owner)->post('/app/team/invite', ['email' => 'new@example.com', 'role' => 'viewer'])->assertSessionHasNoErrors();

        $link = null;
        Mail::assertQueued(TeamInvitationMail::class, function ($mail) use (&$link) {
            $link = $mail->link;

            return true;
        });
        $this->post('/logout');

        $data = ['name' => 'New', 'password' => 'Password1234', 'password_confirmation' => 'Password1234', 'terms' => '1'];
        $this->post($link, $data)->assertRedirect('/app');
        $this->assertSame($owner->business()->id, User::where('email', 'new@example.com')->first()->business()->id);
        $this->post('/logout');
        $this->post($link, $data)->assertStatus(410);
    }

    public function test_a_viewer_cannot_change_products_or_the_team(): void
    {
        $viewer = $this->member($this->user('owner@example.com'), 'viewer');
        $this->actingAs($viewer)->get('/app/products')->assertOk();
        $this->get('/app/products/create')->assertForbidden();
        $this->post('/app/products', ['name' => 'X', 'price' => '1', 'status' => 'active'])->assertForbidden();
        $this->post('/app/team/invite', ['email' => 'x@example.com', 'role' => 'manager'])->assertForbidden();
    }

    public function test_an_owner_cannot_manage_another_business(): void
    {
        $first = $this->user('one@example.com');
        [$invitation] = BusinessInvitation::issue($first->business(), 'a@example.com', 'viewer', $first->id);
        $this->actingAs($this->user('two@example.com'))->delete('/app/team/invitations/'.$invitation->id)->assertNotFound();
    }

    public function test_two_factor_is_required_at_login_once_turned_on(): void
    {
        $user = $this->user('a@example.com');
        $secret = (new Google2FA())->generateSecretKey(32);
        $user->forceFill(['two_factor_secret' => $secret, 'two_factor_confirmed_at' => now()])->save();

        $this->post('/login', ['email' => 'a@example.com', 'password' => 'Password1234'])->assertRedirect('/two-factor');
        $this->assertGuest('web');
        $this->post('/two-factor', ['code' => (new Google2FA())->getCurrentOtp($secret)])->assertRedirect('/app');
        $this->assertAuthenticatedAs($user, 'web');
    }

    public function test_the_email_changes_only_after_confirmation(): void
    {
        $user = $this->user('a@example.com');
        $this->actingAs($user)->put('/app/profile', [
            'name' => 'A', 'email' => 'b@example.com', 'current_password' => 'Password1234',
            'timezone' => 'UTC', 'display_currency' => 'USD', 'theme' => 'system',
        ])->assertSessionHasNoErrors();
        $this->assertSame('a@example.com', $user->fresh()->email);

        $link = null;
        Mail::assertQueued(ConfirmNewEmailMail::class, function ($mail) use (&$link) {
            $link = $mail->link;

            return true;
        });
        $this->get($link)->assertRedirect('/app/profile');
        $this->assertSame('b@example.com', $user->fresh()->email);
    }

    public function test_publishing_a_legal_page_keeps_the_old_version(): void
    {
        $admin = Admin::create(['name' => 'S', 'email' => 's@example.com', 'password' => 'Password1234', 'role_id' => Role::idFor('super-admin'), 'status' => 'active']);
        $this->actingAs($admin, 'admin')->put('/admin/legal/privacy-policy', ['title' => 'Privacy Policy', 'body' => "## New\n\nText"])->assertSessionHasNoErrors();
        $this->assertSame(2, LegalDocument::current('privacy-policy')->version);
        $this->assertDatabaseHas('audit_logs', ['action' => 'legal.published']);
    }

    public function test_an_admin_without_permission_is_refused(): void
    {
        $admin = Admin::create(['name' => 'F', 'email' => 'f@example.com', 'password' => 'Password1234', 'role_id' => Role::idFor('finance'), 'status' => 'active']);
        $this->actingAs($admin, 'admin')->get('/admin/team')->assertForbidden();
        $this->post('/admin/team/invite', ['name' => 'X', 'email' => 'x@example.com', 'role_id' => Role::idFor('finance')])->assertForbidden();
    }

    public function test_brevo_webhooks_need_the_token_and_are_counted_once(): void
    {
        config(['services.brevo.webhook_token' => 'test-token']);
        $body = ['event' => 'hard_bounce', 'message-id' => '<1@x>', 'email' => 'gone@example.com', 'ts_event' => 1];
        $this->postJson('/webhooks/mail/brevo?token=wrong', $body)->assertForbidden();
        $this->postJson('/webhooks/mail/brevo?token=test-token', $body)->assertOk();
        $this->postJson('/webhooks/mail/brevo?token=test-token', $body)->assertOk();
        $this->assertDatabaseCount('webhook_events', 1);
        $this->assertDatabaseHas('suppressions', ['email' => 'gone@example.com']);
    }
}
