<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Branch;
use App\Models\QueueToken;
use App\Models\Service;
use App\Services\QueueManagementService;
use Carbon\Carbon;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class QueueManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_walk_in_token_generation_and_sequencing(): void
    {
        $branch = Branch::first();
        $service = Service::where('slug', 'general-medical-consultation')->first();

        $queueService = new QueueManagementService();

        // 1st Token
        $token1 = $queueService->generateTokenForWalkIn($branch->id, $service->id, 'Patient Alpha', '+880 1711 000001');
        $this->assertEquals('G001', $token1->token_number);
        $this->assertEquals(1, $token1->daily_sequence);
        $this->assertEquals(QueueToken::STATUS_WAITING, $token1->status);

        // 2nd Token
        $token2 = $queueService->generateTokenForWalkIn($branch->id, $service->id, 'Patient Beta', '+880 1711 000002');
        $this->assertEquals('G002', $token2->token_number);
        $this->assertEquals(2, $token2->daily_sequence);
    }

    public function test_appointment_check_in_generates_high_priority_token(): void
    {
        $branch = Branch::first();
        $service = Service::first();

        $appointment = Appointment::create([
            'reference_code' => 'APT-CHECKIN-TEST',
            'branch_id' => $branch->id,
            'service_id' => $service->id,
            'customer_name' => 'Booked Customer',
            'customer_phone' => '+880 1711 555555',
            'appointment_date' => Carbon::now($branch->timezone)->toDateString(),
            'start_time' => '10:00:00',
            'end_time' => '10:15:00',
            'duration_minutes' => 15,
            'status' => Appointment::STATUS_CONFIRMED,
        ]);

        $queueService = new QueueManagementService();
        $token = $queueService->generateTokenForAppointment($appointment);

        $this->assertNotNull($token);
        $this->assertEquals(QueueToken::PRIORITY_HIGH, $token->priority);
        $this->assertEquals(Appointment::STATUS_CHECKED_IN, $appointment->fresh()->status);
        $this->assertNotNull($appointment->fresh()->checked_in_at);
    }

    public function test_counter_call_next_respects_priority(): void
    {
        $branch = Branch::first();
        $service = Service::where('slug', 'general-medical-consultation')->first();
        $queueService = new QueueManagementService();

        // 1. Walk-in customer arrives first (Priority = 2)
        $walkin = $queueService->generateTokenForWalkIn($branch->id, $service->id, 'Walkin Person', '+880 1711 123456');

        // 2. Booked customer checks in second (Priority = 1)
        $appointment = Appointment::create([
            'reference_code' => 'APT-PRIO-TEST',
            'branch_id' => $branch->id,
            'service_id' => $service->id,
            'customer_name' => 'VIP Booked Person',
            'customer_phone' => '+880 1711 654321',
            'appointment_date' => Carbon::now($branch->timezone)->toDateString(),
            'start_time' => '10:30:00',
            'end_time' => '10:45:00',
            'duration_minutes' => 15,
            'status' => Appointment::STATUS_CONFIRMED,
        ]);
        $bookedToken = $queueService->generateTokenForAppointment($appointment);

        // Call Next at Counter 1: Even though walk-in arrived first, the BOOKED token (Priority 1) MUST be called first!
        $called = $queueService->callNext($branch->id, 'Counter 1', $service->id);

        $this->assertNotNull($called);
        $this->assertEquals($bookedToken->id, $called->id, 'Priority 1 (Booked) must be called ahead of Priority 2 (Walk-in)');
        $this->assertEquals(QueueToken::STATUS_SERVING, $called->status);
        $this->assertEquals('Counter 1', $called->counter_number);
    }

    public function test_complete_and_transfer_operations(): void
    {
        $branch = Branch::first();
        $service1 = Service::first();
        $service2 = Service::where('id', '!=', $service1->id)->first();
        $queueService = new QueueManagementService();

        $token = $queueService->generateTokenForWalkIn($branch->id, $service1->id, 'Test Transfer', '+880 1711 777777');
        $called = $queueService->callNext($branch->id, 'Room 101', $service1->id);

        $this->assertEquals(QueueToken::STATUS_SERVING, $called->status);

        // Transfer to Service 2
        $transferred = $queueService->transferToken($called, $service2->id);
        $this->assertEquals($service2->id, $transferred->service_id);
        $this->assertEquals(QueueToken::STATUS_WAITING, $transferred->status);

        // Call again and complete
        $calledAgain = $queueService->callNext($branch->id, 'Room 202', $service2->id);
        $completed = $queueService->completeToken($calledAgain);

        $this->assertEquals(QueueToken::STATUS_COMPLETED, $completed->status);
        $this->assertNotNull($completed->serving_end_at);
    }
}
