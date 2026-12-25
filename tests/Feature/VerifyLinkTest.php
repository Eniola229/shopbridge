<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\QueuedVerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class VerifyLinkTest extends TestCase
{
    use RefreshDatabase;

    private function user(): User
    {
        $this->withoutVite();

        return User::forceCreate(['name' => 'Ada', 'email' => 'ada@example.com', 'password' => 'Secret12345']);
    }

    /** The link exactly as it goes into the email, built as a queue worker would with this APP_URL. */
    private function link(User $user, string $appUrl): string
    {
        config(['app.url' => $appUrl]);
        URL::forceRootUrl($appUrl);
        URL::forceScheme(parse_url($appUrl, PHP_URL_SCHEME));
        $url = (new QueuedVerifyEmail())->toMail($user)->actionUrl;
        URL::forceRootUrl(null);
        URL::forceScheme(null);

        return $url;
    }

    private function openOn(string $link, string $origin)
    {
        return $this->get($origin.parse_url($link, PHP_URL_PATH).'?'.parse_url($link, PHP_URL_QUERY));
    }

    public static function origins(): array
    {
        return [
            'same address' => ['https://shop.test', 'https://shop.test'],
            'APP_URL http, site https' => ['http://shop.test', 'https://shop.test'],
            'other domain in worker' => ['https://app.pxxl.test', 'https://shop.test'],
            'www added' => ['https://shop.test', 'https://www.shop.test'],
        ];
    }

    /** @dataProvider origins */
    #[\PHPUnit\Framework\Attributes\DataProvider('origins')]
    public function test_link_verifies(string $appUrl, string $opened): void
    {
        $user = $this->user();
        $link = $this->link($user, $appUrl);
        $this->actingAs($user);
        $this->openOn($link, $opened)->assertRedirect();
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
    }

    public function test_tracking_parameters_do_not_break_the_link(): void
    {
        $user = $this->user();
        $link = $this->link($user, 'https://shop.test').'&utm_source=brevo&utm_medium=email';
        $this->actingAs($user);
        $this->openOn($link, 'https://shop.test')->assertRedirect();
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
    }

    public function test_link_works_for_24_hours_then_offers_a_resend(): void
    {
        $user = $this->user();
        $link = $this->link($user, 'https://shop.test');
        $this->actingAs($user);
        $this->travel(24 * 60 + 1)->minutes();
        $this->openOn($link, 'https://shop.test')->assertRedirect(route('verification.notice'));
        $this->assertFalse($user->fresh()->hasVerifiedEmail());
        $this->get(route('verification.notice'))->assertSee('expired')->assertSee('Send the link again');
    }

    public function test_altered_link_is_refused(): void
    {
        $user = $this->user();
        $link = preg_replace('/expires=\d+/', 'expires=9999999999', $this->link($user, 'https://shop.test'));
        $this->actingAs($user);
        $this->openOn($link, 'https://shop.test');
        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }
}
