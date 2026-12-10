<?php

namespace Tests\Feature\Api;

use App\Models\Appointment;
use App\Models\Branch;
use App\Models\QueueToken;
use App\Models\Service;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ReceptionControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
    }

    public function test_customer_cannot_access_reception_endpoints_returns_403(): void
    {
        $customer = User::query()->where('email', 'customer@slotwise.com')->firstOrFail();
        Sanctum::actingAs($customer);

        $this->getJson('/api/v1/reception/desk')->assertForbidden();
        $this->postJson('/api/v1/reception/walkin', [])->assertForbidden();
    }

    public function test_receptionist_can_load_desk_with_search_filter(): void
    {
        $receptionist = User::query()->where('email', 'reception@slotwise.com')->firstOrFail();
        $branch = Branch::query()->findOrFail($receptionist->branch_id);
        $service = Service::query()->firstOrFail();
        $today = Carbon::now($branch->timezone)->toDateString();

        Appointment::query()->create([
            'reference_code' => 'APT-SEARCH-101',
            'branch_id' => $branch->id,
            'service_id' => $service->id,
            'customer_name' => 'Rahim Uddin',
            'customer_phone' => '+8801711223344',
            'appointment_date' => $today,
            'start_time' => '10:00:00',
            'end_time' => '10:15:00',
            'duration_minutes' => 15,
            'status' => Appointment::STATUS_CONFIRMED,
        ]);

        Appointment::query()->create([
            'reference_code' => 'APT-OTHER-202',
            'branch_id' => $branch->id,
            'service_id' => $service->id,
            'customer_name' => 'Karim Hasan',
            'customer_phone' => '+8801799887766',
            'appointment_date' => $today,
            'start_time' => '10:30:00',
            'end_time' => '10:45:00',
            'duration_minutes' => 15,
            'status' => Appointment::STATUS_CONFIRMED,
        ]);

        Sanctum::actingAs($receptionist);

        $response = $this->getJson('/api/v1/reception/desk?search=Rahim');

        $response->assertOk()
            ->assertJsonPath('branch.id', $branch->id)
            ->assertJsonCount(1, 'today_appointments')
            ->assertJsonPath('today_appointments.0.reference_code', 'APT-SEARCH-101')
            ->assertJsonPath('today_appointments.0.can_be_checked_in', true);
    }

    public function test_receptionist_can_issue_walk_in_token(): void
    {
        $receptionist = User::query()->where('email', 'reception@slotwise.com')->firstOrFail();
        $service = Service::query()->where('slug', 'general-medical-consultation')->firstOrFail();

        Sanctum::actingAs($receptionist);

        $response = $this->postJson('/api/v1/reception/walkin', [
            'branch_id' => $receptionist->branch_id,
            'service_id' => $service->id,
            'customer_name' => 'Walk In Guest',
            'customer_phone' => '+8801811000099',
        ]);

        $response->assertCreated()
            ->assertJsonPath('token.token_number', 'G001')
            ->assertJsonPath('token.customer_name', 'Walk In Guest')
            ->assertJsonPath('token.status', QueueToken::STATUS_WAITING);

        $this->assertDatabaseHas('queue_tokens', [
            'token_number' => 'G001',
            'customer_name' => 'Walk In Guest',
        ]);
    }

    public function test_receptionist_can_check_in_today_appointment(): void
    {
        $receptionist = User::query()->where('email', 'reception@slotwise.com')->firstOrFail();
        $branch = Branch::query()->findOrFail($receptionist->branch_id);
        $service = Service::query()->where('slug', 'general-medical-consultation')->firstOrFail();

        $appointment = Appointment::query()->create([
            'reference_code' => 'APT-CHK-555',
            'branch_id' => $branch->id,
            'service_id' => $service->id,
            'customer_name' => 'Booked Patient',
            'customer_phone' => '+8801711555555',
            'appointment_date' => Carbon::now($branch->timezone)->toDateString(),
            'start_time' => '11:00:00',
            'end_time' => '11:15:00',
            'duration_minutes' => 15,
            'status' => Appointment::STATUS_CONFIRMED,
        ]);

        Sanctum::actingAs($receptionist);

        $response = $this->postJson("/api/v1/reception/checkin/{$appointment->id}");

        $response->assertCreated()
            ->assertJsonPath('token.priority', QueueToken::PRIORITY_HIGH)
            ->assertJsonPath('token.priority_label', 'Booked');

        $this->assertDatabaseHas('appointments', [
            'id' => $appointment->id,
            'status' => Appointment::STATUS_CHECKED_IN,
        ]);
    }

    public function test_reception_queue_lifecycle_call_next_recall_transfer_skip_and_complete(): void
    {
        $receptionist = User::query()->where('email', 'reception@slotwise.com')->firstOrFail();
        $service1 = Service::query()->where('slug', 'general-medical-consultation')->firstOrFail();
        $service2 = Service::query()->where('slug', 'dental-checkup-polishing')->firstOrFail();

        Sanctum::actingAs($receptionist);

        // Issue two walk-ins
        $first = $this->postJson('/api/v1/reception/walkin', [
            'branch_id' => $receptionist->branch_id,
            'service_id' => $service1->id,
            'customer_name' => 'Patient One',
        ])->assertCreated()->json('token');

        $second = $this->postJson('/api/v1/reception/walkin', [
            'branch_id' => $receptionist->branch_id,
            'service_id' => $service1->id,
            'customer_name' => 'Patient Two',
        ])->assertCreated()->json('token');

        // Call Next -> calls Patient One
        $this->postJson('/api/v1/reception/call-next', [
            'branch_id' => $receptionist->branch_id,
            'counter_number' => 'Counter 1',
            'service_id' => $service1->id,
        ])->assertOk()
            ->assertJsonPath('token.id', $first['id'])
            ->assertJsonPath('token.status', QueueToken::STATUS_SERVING)
            ->assertJsonPath('token.counter_number', 'Counter 1');

        // Recall Patient One
        $this->postJson("/api/v1/reception/recall/{$first['id']}")
            ->assertOk()
            ->assertJsonPath('token.recall_count', 1);

        // Complete Patient One
        $this->postJson("/api/v1/reception/complete/{$first['id']}")
            ->assertOk()
            ->assertJsonPath('token.status', QueueToken::STATUS_COMPLETED);

        // Transfer Patient Two to Dental
        $this->postJson("/api/v1/reception/transfer/{$second['id']}", [
            'new_service_id' => $service2->id,
        ])->assertOk()
            ->assertJsonPath('token.service.id', $service2->id)
            ->assertJsonPath('token.status', QueueToken::STATUS_WAITING);

        // Call Next for Dental -> calls Patient Two, then Skip
        $this->postJson('/api/v1/reception/call-next', [
            'branch_id' => $receptionist->branch_id,
            'counter_number' => 'Dental Suite 202',
            'service_id' => $service2->id,
        ])->assertOk()
            ->assertJsonPath('token.id', $second['id']);

        $this->postJson("/api/v1/reception/skip/{$second['id']}", [
            'reason' => 'No response at counter',
        ])->assertOk()
            ->assertJsonPath('token.status', QueueToken::STATUS_SKIPPED);
    }

    public function test_call_next_returns_404_when_queue_is_empty(): void
    {
        $receptionist = User::query()->where('email', 'reception@slotwise.com')->firstOrFail();
        Sanctum::actingAs($receptionist);

        $response = $this->postJson('/api/v1/reception/call-next', [
            'branch_id' => $receptionist->branch_id,
            'counter_number' => 'Counter 1',
        ]);

        $response->assertNotFound()
            ->assertExactJson([
                'message' => 'No customers currently waiting in this queue.',
            ]);
    }
}
