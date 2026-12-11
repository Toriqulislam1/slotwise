<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_login_page_can_be_rendered(): void
    {
        $response = $this->get('/login');
        $response->assertStatus(200);
        $response->assertSee('SlotWise');
    }

    public function test_users_can_authenticate_using_the_login_screen(): void
    {
        $response = $this->post('/login', [
            'email' => 'superadmin@slotwise.com',
            'password' => 'password123',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect('/admin/dashboard');
    }

    public function test_customer_redirects_to_customer_appointments(): void
    {
        $response = $this->post('/login', [
            'email' => 'customer@slotwise.com',
            'password' => 'password123',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect('/customer/appointments');
    }

    public function test_users_can_not_authenticate_with_invalid_password(): void
    {
        $response = $this->post('/login', [
            'email' => 'superadmin@slotwise.com',
            'password' => 'wrong-password',
        ]);

        $this->assertGuest();
    }

    public function test_authenticated_user_visiting_login_redirects_to_dashboard(): void
    {
        $user = User::where('email', 'superadmin@slotwise.com')->first();
        $response = $this->actingAs($user)->get('/login');
        $response->assertRedirect('/admin/dashboard');
    }

    public function test_authenticated_user_visiting_root_redirects_to_dashboard(): void
    {
        $user = User::where('email', 'superadmin@slotwise.com')->first();
        $response = $this->actingAs($user)->get('/');
        $response->assertRedirect('/admin/dashboard');
    }

    public function test_authenticated_customer_visiting_login_redirects_to_appointments(): void
    {
        $user = User::where('email', 'customer@slotwise.com')->first();
        $response = $this->actingAs($user)->get('/login');
        $response->assertRedirect('/customer/appointments');
    }

    public function test_reverse_proxy_https_header_is_trusted(): void
    {
        $response = $this->withServerVariables([
            'HTTP_X_FORWARDED_PROTO' => 'https',
            'REMOTE_ADDR' => '172.67.160.30',
        ])->get('/');

        $this->assertTrue(request()->isSecure());
        $response->assertRedirect('https://localhost:8000/login');
    }
}
