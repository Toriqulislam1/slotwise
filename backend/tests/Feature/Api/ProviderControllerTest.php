<?php

namespace Tests\Feature\Api;

use App\Models\Branch;
use App\Models\QueueToken;
use App\Models\Service;
use App\Models\User;
use App\Services\QueueManagementService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProviderControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
    }

    public function test_customer_cannot_access_provider_endpoints_returns_403(): void
    {
        $customer = User::query()->where('email', 'customer@slotwise.com')->firstOrFail();
        Sanctum::actingAs($customer);

        $this->getJson('/api/v1/provider/queue')->assertForbidden();
        $this->postJson('/api/v1/provider/call-next')->assertForbidden();
    }

    public function test_service_provider_can_load_queue_call_next_and_complete_consultation(): void
    {
        $doctorUser = User::query()->where('email', 'doctor1@slotwise.com')->firstOrFail();
        $provider = $doctorUser->serviceProvider;
        $branch = Branch::query()->where('code', 'DHK-01')->firstOrFail();
        $cardioService = Service::query()->where('slug', 'cardiology-specialist-consultation')->firstOrFail();

        $token = (new QueueManagementService)->generateTokenForWalkIn(
            $branch->id,
            $cardioService->id,
            'Cardiac Patient',
            '+8801711888888',
            $provider->id,
        );

        Sanctum::actingAs($doctorUser);

        // 1. Load queue
        $queueResponse = $this->getJson('/api/v1/provider/queue');

        $queueResponse->assertOk()
            ->assertJsonPath('provider.id', $provider->id)
            ->assertJsonPath('provider.room_number', 'Consultation Room 101')
            ->assertJsonPath('currently_serving', null)
            ->assertJsonCount(1, 'waiting_tokens')
            ->assertJsonPath('waiting_tokens.0.token_number', $token->token_number);

        // 2. Call next patient into room
        $callResponse = $this->postJson('/api/v1/provider/call-next');

        $callResponse->assertOk()
            ->assertJsonPath('token.id', $token->id)
            ->assertJsonPath('token.status', QueueToken::STATUS_SERVING)
            ->assertJsonPath('token.counter_number', 'Consultation Room 101');

        // 3. Reload queue -> shows currently_serving
        $this->getJson('/api/v1/provider/queue')
            ->assertOk()
            ->assertJsonPath('currently_serving.id', $token->id)
            ->assertJsonCount(0, 'waiting_tokens');

        // 4. Complete consultation
        $this->postJson("/api/v1/provider/complete/{$token->id}")
            ->assertOk()
            ->assertJsonPath('token.status', QueueToken::STATUS_COMPLETED);

        $this->assertDatabaseHas('queue_tokens', [
            'id' => $token->id,
            'status' => QueueToken::STATUS_COMPLETED,
        ]);
    }

    public function test_provider_call_next_returns_404_when_no_waiting_patients(): void
    {
        $doctorUser = User::query()->where('email', 'doctor1@slotwise.com')->firstOrFail();
        Sanctum::actingAs($doctorUser);

        $this->postJson('/api/v1/provider/call-next')
            ->assertNotFound()
            ->assertExactJson([
                'message' => 'No waiting patients found for your services right now.',
            ]);
    }

    public function test_provider_call_next_ignores_walk_ins_for_unassigned_services(): void
    {
        $doctor1User = User::query()->where('email', 'doctor1@slotwise.com')->firstOrFail();
        $branch = Branch::query()->where('code', 'DHK-01')->firstOrFail();
        $dentalService = Service::query()->where('slug', 'dental-checkup-polishing')->firstOrFail();

        // Walk-in for Dental (Dr. Chen does Cardiology + General, NOT Dental)
        (new QueueManagementService)->generateTokenForWalkIn(
            $branch->id,
            $dentalService->id,
            'Dental Walkin',
            '+8801711999999',
        );

        Sanctum::actingAs($doctor1User);

        $this->postJson('/api/v1/provider/call-next')
            ->assertNotFound()
            ->assertExactJson([
                'message' => 'No waiting patients found for your services right now.',
            ]);
    }

    public function test_super_admin_can_view_provider_console_with_provider_selector(): void
    {
        $superAdmin = User::query()->where('email', 'superadmin@slotwise.com')->firstOrFail();
        Sanctum::actingAs($superAdmin);

        $response = $this->getJson('/api/v1/provider/queue');

        $response->assertOk()
            ->assertJsonPath('can_switch_provider', true)
            ->assertJsonCount(2, 'providers');
    }

    public function test_admin_can_access_provider_console_and_switch_specialist(): void
    {
        $admin = User::query()->where('email', 'admin@slotwise.com')->firstOrFail();
        $doctor2 = User::query()->where('email', 'doctor2@slotwise.com')->firstOrFail();
        $provider2 = $doctor2->serviceProvider;

        Sanctum::actingAs($admin);

        $response = $this->getJson("/api/v1/provider/queue?provider_id={$provider2->id}");

        $response->assertOk()
            ->assertJsonPath('can_switch_provider', true)
            ->assertJsonPath('provider.id', $provider2->id)
            ->assertJsonPath('provider.name', 'Dr. Sarah Jenkins, MBBS, BDS')
            ->assertJsonCount(2, 'providers');
    }

    public function test_second_doctor_opens_own_console_and_cannot_switch_to_another_doctor(): void
    {
        $doctor1 = User::query()->where('email', 'doctor1@slotwise.com')->firstOrFail();
        $doctor2 = User::query()->where('email', 'doctor2@slotwise.com')->firstOrFail();

        Sanctum::actingAs($doctor2);

        $response = $this->getJson("/api/v1/provider/queue?provider_id={$doctor1->serviceProvider->id}");

        $response->assertOk()
            ->assertJsonPath('can_switch_provider', false)
            ->assertJsonPath('provider.id', $doctor2->serviceProvider->id)
            ->assertJsonPath('provider.name', 'Dr. Sarah Jenkins, MBBS, BDS')
            ->assertJsonPath('provider.room_number', 'Dental Suite 202')
            ->assertJsonCount(0, 'providers');
    }
}
