<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Service;
use App\Models\User;
use App\Services\QueueManagementService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProviderConsoleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
    }

    public function test_customer_cannot_access_provider_console_web(): void
    {
        $customer = User::query()->where('email', 'customer@slotwise.com')->firstOrFail();

        $response = $this->actingAs($customer)->get('/provider/queue');

        $response->assertForbidden();
    }

    public function test_service_provider_can_access_provider_console_web(): void
    {
        $doctor = User::query()->where('email', 'doctor1@slotwise.com')->firstOrFail();

        $response = $this->actingAs($doctor)->get('/provider/queue');

        $response->assertOk()
            ->assertSee('Dr. Robert Chen, MD')
            ->assertSee('Cardiologist &amp; Heart Specialist', false);
    }

    public function test_super_admin_can_access_provider_console_without_error(): void
    {
        $superAdmin = User::query()->where('email', 'superadmin@slotwise.com')->firstOrFail();

        $response = $this->actingAs($superAdmin)->get('/provider/queue');

        $response->assertOk()
            ->assertSee('Dr. Robert Chen, MD');
    }

    public function test_super_admin_can_switch_provider_in_console(): void
    {
        $superAdmin = User::query()->where('email', 'superadmin@slotwise.com')->firstOrFail();
        $doctor2 = User::query()->where('email', 'doctor2@slotwise.com')->firstOrFail();
        $provider2 = $doctor2->serviceProvider;

        $response = $this->actingAs($superAdmin)->get("/provider/queue?provider_id={$provider2->id}");

        $response->assertOk()
            ->assertSee('Dr. Sarah Jenkins, MBBS, BDS');
    }

    public function test_provider_can_call_next_patient_via_web_console(): void
    {
        $doctor = User::query()->where('email', 'doctor1@slotwise.com')->firstOrFail();
        $provider = $doctor->serviceProvider;
        $branch = Branch::query()->where('code', 'DHK-01')->firstOrFail();
        $service = Service::query()->where('slug', 'cardiology-specialist-consultation')->firstOrFail();

        $token = (new QueueManagementService)->generateTokenForWalkIn(
            $branch->id,
            $service->id,
            'Rahim Uddin',
            '+8801711222333',
            $provider->id
        );

        $response = $this->actingAs($doctor)->post('/provider/call-next');

        $response->assertRedirect()
            ->assertSessionHas('success');
    }
}
