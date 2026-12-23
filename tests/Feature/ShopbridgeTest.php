<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ShopbridgeTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $email): User
    {
        return User::create(['name' => 'Test', 'email' => $email, 'password' => 'Password1234', 'email_verified_at' => now()]);
    }

    public function test_public_pages_open(): void
    {
        foreach (['/', '/features', '/features/store', '/pricing', '/help', '/contact', '/legal/privacy-policy', '/login', '/register', '/forgot-password', '/admin/login'] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_a_user_can_add_a_product(): void
    {
        $this->actingAs($this->user('a@example.com'))->get('/app')->assertOk();
        $this->get('/app/products/create')->assertOk();
        $this->post('/app/products', ['name' => 'Bag', 'price' => '12.50', 'status' => 'active'])->assertRedirect('/app/products');
        $this->assertDatabaseHas('products', ['name' => 'Bag', 'price_minor' => 1250]);
    }

    public function test_another_business_cannot_see_or_change_a_product(): void
    {
        $this->actingAs($this->user('a@example.com'))->post('/app/products', ['name' => 'Secret', 'price' => '1', 'status' => 'draft']);
        $id = Product::withoutGlobalScopes()->value('id');

        $this->actingAs($this->user('b@example.com'));
        $this->get('/app/products')->assertOk()->assertDontSee('Secret');
        $this->get("/app/products/$id/edit")->assertNotFound();
        $this->delete("/app/products/$id")->assertNotFound();
    }

    public function test_registration_needs_the_terms(): void
    {
        $this->post('/register', ['name' => 'N', 'email' => 'n@example.com', 'password' => 'Password1234', 'password_confirmation' => 'Password1234'])
            ->assertSessionHasErrors('terms');
    }
}
