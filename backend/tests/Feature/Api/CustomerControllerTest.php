<?php

namespace Tests\Feature\Api;

use App\Models\Appointment;
use App\Models\Branch;
use App\Models\Service;
use App\Models\ServiceProvider;
use App\Models\User;
use App\Services\AppointmentBookingService;
use App\Services\QueueManagementService;
use Carbon\Carbon;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CustomerControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
    }

    public function test_customer_endpoints_require_authentication(): void
    {
        $this->getJson('/api/v1/customer/appointments')->assertUnauthorized();
        $this->getJson('/api/v1/customer/booking-options')->assertUnauthorized();
        $this->postJson('/api/v1/customer/appointments', [])->assertUnauthorized();
    }

    public function test_customer_can_fetch_booking_options_with_branches_services_and_providers(): void
    {
        $customer = User::query()->where('email', 'customer@slotwise.com')->firstOrFail();
        Sanctum::actingAs($customer);

        $response = $this->getJson('/api/v1/customer/booking-options');

        $response->assertOk()
            ->assertJsonCount(2, 'branches')
            ->assertJsonCount(3, 'services')
            ->assertJsonCount(2, 'providers')
            ->assertJsonPath('branches.0.code', 'DHK-01')
            ->assertJsonStructure([
                'branches' => [['id', 'name', 'code', 'service_ids']],
                'services' => [['id', 'name', 'duration_minutes', 'price']],
                'providers' => [['id', 'name', 'specialization', 'branch_ids', 'service_ids']],
            ]);

        // Verify Chittagong branch also generates slots on an open day (Monday)
        $ctgBranch = Branch::query()->where('code', 'CTG-01')->firstOrFail();
        $generalService = Service::query()->where('slug', 'general-medical-consultation')->firstOrFail();
        $nextMonday = Carbon::now($ctgBranch->timezone)->next(Carbon::MONDAY)->toDateString();

        $slotsResponse = $this->getJson(
            "/api/v1/slots?branch_id={$ctgBranch->id}&service_id={$generalService->id}&date={$nextMonday}",
        );

        $slotsResponse->assertOk()
            ->assertJsonPath('success', true);
        $this->assertGreaterThan(0, $slotsResponse->json('available_slots_count'));
    }

    public function test_customer_can_book_appointment_and_see_it_in_upcoming_list(): void
    {
        $customer = User::query()->where('email', 'customer@slotwise.com')->firstOrFail();
        $branch = Branch::query()->where('code', 'DHK-01')->firstOrFail();
        $service = Service::query()->where('slug', 'general-medical-consultation')->firstOrFail();
        $provider = ServiceProvider::query()->firstOrFail();
        $targetDate = Carbon::now()->next(Carbon::MONDAY)->toDateString();

        Sanctum::actingAs($customer);

        $createResponse = $this->postJson('/api/v1/customer/appointments', [
            'branch_id' => $branch->id,
            'service_id' => $service->id,
            'provider_id' => $provider->id,
            'appointment_date' => $targetDate,
            'start_time' => '10:00',
            'customer_name' => $customer->name,
            'customer_phone' => $customer->phone,
            'customer_email' => $customer->email,
            'notes' => 'Annual checkup',
        ]);

        $createResponse->assertCreated()
            ->assertJsonPath('appointment.status', Appointment::STATUS_CONFIRMED)
            ->assertJsonPath('appointment.branch.id', $branch->id)
            ->assertJsonPath('appointment.service.id', $service->id)
            ->assertJsonPath('appointment.can_be_cancelled', true);

        $referenceCode = $createResponse->json('appointment.reference_code');

        $this->assertDatabaseHas('appointments', [
            'reference_code' => $referenceCode,
            'customer_id' => $customer->id,
            'status' => Appointment::STATUS_CONFIRMED,
        ]);

        $listResponse = $this->getJson('/api/v1/customer/appointments');

        $listResponse->assertOk()
            ->assertJsonCount(1, 'upcoming_appointments')
            ->assertJsonPath('upcoming_appointments.0.reference_code', $referenceCode);
    }

    public function test_booking_already_occupied_slot_returns_409_conflict(): void
    {
        $customer = User::query()->where('email', 'customer@slotwise.com')->firstOrFail();
        $branch = Branch::query()->where('code', 'DHK-01')->firstOrFail();
        $service = Service::query()->where('slug', 'general-medical-consultation')->firstOrFail();
        $provider = ServiceProvider::query()->firstOrFail();
        $targetDate = Carbon::now()->next(Carbon::TUESDAY)->toDateString();

        (new AppointmentBookingService)->bookAppointment([
            'branch_id' => $branch->id,
            'service_id' => $service->id,
            'provider_id' => $provider->id,
            'appointment_date' => $targetDate,
            'start_time' => '11:00',
            'customer_name' => 'Existing Patient',
            'customer_phone' => '+8801700000001',
        ]);

        Sanctum::actingAs($customer);

        $response = $this->postJson('/api/v1/customer/appointments', [
            'branch_id' => $branch->id,
            'service_id' => $service->id,
            'provider_id' => $provider->id,
            'appointment_date' => $targetDate,
            'start_time' => '11:00',
            'customer_name' => $customer->name,
            'customer_phone' => $customer->phone,
        ]);

        $response->assertConflict()
            ->assertExactJson([
                'message' => 'This time slot is already booked for the selected specialist.',
            ]);
    }

    public function test_booking_returns_422_for_missing_required_fields(): void
    {
        $customer = User::query()->where('email', 'customer@slotwise.com')->firstOrFail();
        Sanctum::actingAs($customer);

        $response = $this->postJson('/api/v1/customer/appointments', []);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors([
                'branch_id',
                'service_id',
                'appointment_date',
                'start_time',
                'customer_name',
                'customer_phone',
            ]);
    }

    public function test_customer_can_cancel_own_appointment_and_it_moves_to_past_history(): void
    {
        $customer = User::query()->where('email', 'customer@slotwise.com')->firstOrFail();
        $branch = Branch::query()->where('code', 'DHK-01')->firstOrFail();
        $service = Service::query()->where('slug', 'general-medical-consultation')->firstOrFail();
        $provider = ServiceProvider::query()->firstOrFail();
        $targetDate = Carbon::now()->next(Carbon::WEDNESDAY)->toDateString();

        $appointment = (new AppointmentBookingService)->bookAppointment([
            'branch_id' => $branch->id,
            'service_id' => $service->id,
            'provider_id' => $provider->id,
            'appointment_date' => $targetDate,
            'start_time' => '10:30',
            'customer_id' => $customer->id,
            'customer_name' => $customer->name,
            'customer_phone' => $customer->phone,
        ], $customer);

        Sanctum::actingAs($customer);

        $cancelResponse = $this->postJson("/api/v1/customer/appointments/{$appointment->id}/cancel", [
            'cancellation_reason' => 'Work schedule conflict',
        ]);

        $cancelResponse->assertOk()
            ->assertJsonPath('appointment.status', Appointment::STATUS_CANCELLED)
            ->assertJsonPath('appointment.cancellation_reason', 'Work schedule conflict')
            ->assertJsonPath('appointment.can_be_cancelled', false);

        $listResponse = $this->getJson('/api/v1/customer/appointments');

        $listResponse->assertOk()
            ->assertJsonCount(0, 'upcoming_appointments')
            ->assertJsonCount(1, 'past_appointments')
            ->assertJsonPath('past_appointments.0.reference_code', $appointment->reference_code);
    }

    public function test_customer_cannot_cancel_another_customers_appointment_returns_403(): void
    {
        $owner = User::query()->where('email', 'customer@slotwise.com')->firstOrFail();
        $otherCustomer = User::query()->where('email', 'jane@slotwise.com')->firstOrFail();
        $branch = Branch::query()->where('code', 'DHK-01')->firstOrFail();
        $service = Service::query()->where('slug', 'general-medical-consultation')->firstOrFail();
        $provider = ServiceProvider::query()->firstOrFail();
        $targetDate = Carbon::now()->next(Carbon::THURSDAY)->toDateString();

        $appointment = (new AppointmentBookingService)->bookAppointment([
            'branch_id' => $branch->id,
            'service_id' => $service->id,
            'provider_id' => $provider->id,
            'appointment_date' => $targetDate,
            'start_time' => '11:30',
            'customer_id' => $owner->id,
            'customer_name' => $owner->name,
            'customer_phone' => $owner->phone,
        ], $owner);

        Sanctum::actingAs($otherCustomer);

        $response = $this->postJson("/api/v1/customer/appointments/{$appointment->id}/cancel", [
            'cancellation_reason' => 'Unauthorized attempt',
        ]);

        $response->assertForbidden()
            ->assertExactJson([
                'message' => 'You are not authorized to cancel this appointment.',
            ]);

        $this->assertDatabaseHas('appointments', [
            'id' => $appointment->id,
            'status' => Appointment::STATUS_CONFIRMED,
        ]);
    }

    public function test_customer_can_track_own_queue_token_with_tokens_ahead_and_branch_snapshot(): void
    {
        $customer = User::query()->where('email', 'customer@slotwise.com')->firstOrFail();
        $branch = Branch::query()->where('code', 'DHK-01')->firstOrFail();
        $service = Service::query()->where('slug', 'general-medical-consultation')->firstOrFail();
        $queueService = new QueueManagementService;

        // First person ahead in queue (high priority booked appointment)
        $aheadAppointment = Appointment::query()->create([
            'reference_code' => 'APT-AHEAD-001',
            'branch_id' => $branch->id,
            'service_id' => $service->id,
            'customer_name' => 'Earlier Patient',
            'customer_phone' => '+8801710000001',
            'appointment_date' => Carbon::now($branch->timezone)->toDateString(),
            'start_time' => '09:30:00',
            'end_time' => '09:45:00',
            'duration_minutes' => 15,
            'status' => Appointment::STATUS_CONFIRMED,
        ]);
        $queueService->generateTokenForAppointment($aheadAppointment);

        // Customer's own booked appointment checked in second
        $customerAppointment = Appointment::query()->create([
            'reference_code' => 'APT-MINE-002',
            'branch_id' => $branch->id,
            'service_id' => $service->id,
            'customer_id' => $customer->id,
            'customer_name' => $customer->name,
            'customer_phone' => $customer->phone,
            'appointment_date' => Carbon::now($branch->timezone)->toDateString(),
            'start_time' => '10:00:00',
            'end_time' => '10:15:00',
            'duration_minutes' => 15,
            'status' => Appointment::STATUS_CONFIRMED,
        ]);
        $customerToken = $queueService->generateTokenForAppointment($customerAppointment);

        Sanctum::actingAs($customer);

        $response = $this->getJson("/api/v1/customer/queue/{$customerToken->id}");

        $response->assertOk()
            ->assertJsonPath('token.id', $customerToken->id)
            ->assertJsonPath('token.token_number', $customerToken->token_number)
            ->assertJsonPath('tokens_ahead', 1)
            ->assertJsonPath('estimated_wait_minutes', 15)
            ->assertJsonPath('branch_snapshot.waiting_count', 2);
    }

    public function test_customer_cannot_track_another_customers_queue_token_returns_403(): void
    {
        $owner = User::query()->where('email', 'customer@slotwise.com')->firstOrFail();
        $otherCustomer = User::query()->where('email', 'jane@slotwise.com')->firstOrFail();
        $branch = Branch::query()->where('code', 'DHK-01')->firstOrFail();
        $service = Service::query()->where('slug', 'general-medical-consultation')->firstOrFail();

        $appointment = Appointment::query()->create([
            'reference_code' => 'APT-PRIVATE-003',
            'branch_id' => $branch->id,
            'service_id' => $service->id,
            'customer_id' => $owner->id,
            'customer_name' => $owner->name,
            'customer_phone' => $owner->phone,
            'appointment_date' => Carbon::now($branch->timezone)->toDateString(),
            'start_time' => '10:30:00',
            'end_time' => '10:45:00',
            'duration_minutes' => 15,
            'status' => Appointment::STATUS_CONFIRMED,
        ]);
        $token = (new QueueManagementService)->generateTokenForAppointment($appointment);

        Sanctum::actingAs($otherCustomer);

        $response = $this->getJson("/api/v1/customer/queue/{$token->id}");

        $response->assertForbidden()
            ->assertExactJson([
                'message' => 'You are not authorized to track this queue token.',
            ]);
    }
}
