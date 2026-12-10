<?php

namespace Tests\Feature\Api;

use App\Models\Branch;
use App\Models\User;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RoleAndPermissionSeeder::class);
    }

    public function test_active_user_can_login_and_receive_sanctum_token_with_roles_and_branch(): void
    {
        $branch = Branch::query()->create([
            'name' => 'Dhaka Central Facility',
            'code' => 'DHK-01',
            'email' => 'dhaka@slotwise.local',
            'phone' => '+8801711000001',
            'address' => 'Road 11, Banani',
            'city' => 'Dhaka',
            'timezone' => 'Asia/Dhaka',
            'slot_interval_minutes' => 15,
            'is_active' => true,
        ]);

        $user = User::factory()->create([
            'email' => 'manager@slotwise.test',
            'phone' => '+8801800000003',
            'password' => Hash::make('password123'),
            'branch_id' => $branch->id,
            'status' => 'active',
        ]);
        $user->assignRole('Branch Manager');

        $response = $this->postJson('/api/v1/auth/login', [
            'email' => 'manager@slotwise.test',
            'password' => 'password123',
            'device_name' => 'chrome-web',
        ]);

        $response->assertOk()
            ->assertJsonPath('message', 'Login successful.')
            ->assertJsonPath('token_type', 'Bearer')
            ->assertJsonPath('user.id', $user->id)
            ->assertJsonPath('user.email', 'manager@slotwise.test')
            ->assertJsonPath('user.primary_role', 'Branch Manager')
            ->assertJsonPath('user.roles', ['Branch Manager'])
            ->assertJsonPath('user.branch.id', $branch->id)
            ->assertJsonPath('user.branch.code', 'DHK-01')
            ->assertJsonStructure(['token']);

        $this->assertDatabaseHas('personal_access_tokens', [
            'tokenable_id' => $user->id,
            'tokenable_type' => User::class,
            'name' => 'chrome-web',
        ]);
    }

    public function test_login_returns_401_for_invalid_credentials(): void
    {
        $user = User::factory()->create([
            'email' => 'customer@slotwise.test',
            'password' => Hash::make('password123'),
            'status' => 'active',
        ]);

        $response = $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);

        $response->assertUnauthorized()
            ->assertExactJson([
                'message' => 'The provided credentials do not match our records.',
            ]);

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_login_returns_403_for_inactive_user(): void
    {
        $user = User::factory()->create([
            'email' => 'suspended@slotwise.test',
            'password' => Hash::make('password123'),
            'status' => 'suspended',
        ]);

        $response = $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'password123',
        ]);

        $response->assertForbidden()
            ->assertExactJson([
                'message' => 'Your account is inactive or suspended. Please contact the administrator.',
            ]);

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_login_returns_422_when_required_fields_are_missing(): void
    {
        $response = $this->postJson('/api/v1/auth/login', []);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['email', 'password']);
    }

    public function test_customer_can_register_and_receive_sanctum_token(): void
    {
        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'New Customer',
            'email' => 'new.customer@slotwise.test',
            'phone' => '+8801911000000',
            'password' => 'secret1234',
            'password_confirmation' => 'secret1234',
            'device_name' => 'flutter-web',
        ]);

        $response->assertCreated()
            ->assertJsonPath('message', 'Registration successful! Welcome to SlotWise.')
            ->assertJsonPath('token_type', 'Bearer')
            ->assertJsonPath('user.name', 'New Customer')
            ->assertJsonPath('user.email', 'new.customer@slotwise.test')
            ->assertJsonPath('user.status', 'active')
            ->assertJsonPath('user.roles', ['Customer'])
            ->assertJsonPath('user.primary_role', 'Customer')
            ->assertJsonStructure(['token']);

        $createdUser = User::query()->where('email', 'new.customer@slotwise.test')->first();

        $this->assertNotNull($createdUser);
        $this->assertSame('active', $createdUser->status);
        $this->assertTrue($createdUser->hasRole('Customer'));
        $this->assertDatabaseHas('personal_access_tokens', [
            'tokenable_id' => $createdUser->id,
            'name' => 'flutter-web',
        ]);
    }

    public function test_register_returns_422_for_duplicate_email(): void
    {
        User::factory()->create([
            'email' => 'existing@slotwise.test',
        ]);

        $response = $this->postJson('/api/v1/auth/register', [
            'name' => 'Another User',
            'email' => 'existing@slotwise.test',
            'phone' => '+8801911000001',
            'password' => 'secret1234',
            'password_confirmation' => 'secret1234',
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);
    }

    public function test_authenticated_active_user_can_fetch_profile_from_me_endpoint(): void
    {
        $user = User::factory()->create([
            'name' => 'John Customer',
            'email' => 'john@slotwise.test',
            'phone' => '+8801911222222',
            'status' => 'active',
        ]);
        $user->assignRole('Customer');

        $token = $user->createToken('flutter-web')->plainTextToken;

        $response = $this->withToken($token)->getJson('/api/v1/auth/me');

        $response->assertOk()
            ->assertJsonPath('user.id', $user->id)
            ->assertJsonPath('user.name', 'John Customer')
            ->assertJsonPath('user.email', 'john@slotwise.test')
            ->assertJsonPath('user.roles', ['Customer'])
            ->assertJsonPath('user.primary_role', 'Customer');
    }

    public function test_me_endpoint_returns_401_for_unauthenticated_request(): void
    {
        $response = $this->getJson('/api/v1/auth/me');

        $response->assertUnauthorized();
    }

    public function test_me_endpoint_returns_403_and_revokes_token_when_user_becomes_inactive(): void
    {
        $user = User::factory()->create([
            'status' => 'active',
        ]);
        $user->assignRole('Customer');

        $newAccessToken = $user->createToken('flutter-web');
        $user->update(['status' => 'suspended']);

        $response = $this->withToken($newAccessToken->plainTextToken)->getJson('/api/v1/auth/me');

        $response->assertForbidden()
            ->assertExactJson([
                'message' => 'Your account is inactive or suspended. Please contact the administrator.',
            ]);

        $this->assertDatabaseMissing('personal_access_tokens', [
            'id' => $newAccessToken->accessToken->id,
        ]);
    }

    public function test_authenticated_user_can_logout_and_revoke_current_token(): void
    {
        $user = User::factory()->create([
            'status' => 'active',
        ]);
        $user->assignRole('Customer');

        $firstToken = $user->createToken('device-1');
        $secondToken = $user->createToken('device-2');

        $response = $this->withToken($firstToken->plainTextToken)->postJson('/api/v1/auth/logout');

        $response->assertOk()
            ->assertExactJson([
                'message' => 'You have been successfully logged out.',
            ]);

        $this->assertDatabaseMissing('personal_access_tokens', [
            'id' => $firstToken->accessToken->id,
        ]);
        $this->assertDatabaseHas('personal_access_tokens', [
            'id' => $secondToken->accessToken->id,
        ]);
    }

    public function test_cors_preflight_allows_flutter_web_localhost_origin(): void
    {
        $response = $this->options('/api/v1/auth/login', [], [
            'Origin' => 'http://localhost:54321',
            'Access-Control-Request-Method' => 'POST',
            'Access-Control-Request-Headers' => 'Content-Type, Authorization',
        ]);

        $response->assertNoContent()
            ->assertHeader('Access-Control-Allow-Origin', 'http://localhost:54321');
    }
}
