<?php

namespace Tests\Feature;

use App\Exceptions\SlotAlreadyBookedException;
use App\Models\Appointment;
use App\Models\Branch;
use App\Models\Service;
use App\Models\ServiceProvider;
use App\Models\User;
use App\Services\AppointmentBookingService;
use Carbon\Carbon;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AppointmentBookingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_can_book_valid_appointment(): void
    {
        $branch = Branch::first();
        $service = Service::first();
        $provider = ServiceProvider::first();
        $customer = User::where('email', 'customer@slotwise.com')->first();
        $targetDate = Carbon::now()->next(Carbon::MONDAY)->toDateString();

        $bookingService = new AppointmentBookingService();
        $appointment = $bookingService->bookAppointment([
            'branch_id' => $branch->id,
            'service_id' => $service->id,
            'provider_id' => $provider->id,
            'appointment_date' => $targetDate,
            'start_time' => '10:00:00',
            'customer_name' => 'Alice Walker',
            'customer_phone' => '+880 1711 999999',
            'customer_email' => 'alice@example.com',
            'customer_id' => $customer->id,
            'notes' => 'First consultation',
        ], $customer);

        $this->assertInstanceOf(Appointment::class, $appointment);
        $this->assertEquals(Appointment::STATUS_CONFIRMED, $appointment->status);
        $this->assertStringStartsWith('APT-', $appointment->reference_code);
        $this->assertEquals(1, $appointment->statusHistories()->count());
        $this->assertEquals(Appointment::STATUS_CONFIRMED, $appointment->statusHistories->first()->to_status);
    }

    public function test_double_booking_same_slot_is_strictly_prevented(): void
    {
        $branch = Branch::first();
        $service = Service::first();
        $provider = ServiceProvider::first();
        $targetDate = Carbon::now()->next(Carbon::TUESDAY)->toDateString();

        $bookingService = new AppointmentBookingService();

        // 1st Booking succeeds
        $first = $bookingService->bookAppointment([
            'branch_id' => $branch->id,
            'service_id' => $service->id,
            'provider_id' => $provider->id,
            'appointment_date' => $targetDate,
            'start_time' => '11:00:00',
            'customer_name' => 'First Patient',
            'customer_phone' => '+880 1711 111111',
        ]);
        $this->assertNotNull($first);

        // 2nd Booking for exact same slot MUST throw SlotAlreadyBookedException
        $this->expectException(SlotAlreadyBookedException::class);

        $bookingService->bookAppointment([
            'branch_id' => $branch->id,
            'service_id' => $service->id,
            'provider_id' => $provider->id,
            'appointment_date' => $targetDate,
            'start_time' => '11:00:00',
            'customer_name' => 'Second Conflicting Patient',
            'customer_phone' => '+880 1711 222222',
        ]);
    }

    public function test_overlapping_appointment_is_prevented(): void
    {
        $branch = Branch::first();
        $service = Service::where('duration_minutes', '>=', 20)->first() ?? Service::first();
        $provider = ServiceProvider::first();
        $targetDate = Carbon::now()->next(Carbon::WEDNESDAY)->toDateString();

        $bookingService = new AppointmentBookingService();

        // Books 11:00 to 11:20
        $bookingService->bookAppointment([
            'branch_id' => $branch->id,
            'service_id' => $service->id,
            'provider_id' => $provider->id,
            'appointment_date' => $targetDate,
            'start_time' => '11:00:00',
            'customer_name' => 'Main Patient',
            'customer_phone' => '+880 1711 333333',
        ]);

        // Attempt to book 11:10 (inside the 11:00-11:20 block)
        $this->expectException(SlotAlreadyBookedException::class);

        $bookingService->bookAppointment([
            'branch_id' => $branch->id,
            'service_id' => $service->id,
            'provider_id' => $provider->id,
            'appointment_date' => $targetDate,
            'start_time' => '11:10:00',
            'customer_name' => 'Overlapping Patient',
            'customer_phone' => '+880 1711 444444',
        ]);
    }

    public function test_appointment_cancellation_and_history(): void
    {
        $branch = Branch::first();
        $service = Service::first();
        $provider = ServiceProvider::first();
        $targetDate = Carbon::now()->next(Carbon::THURSDAY)->toDateString();

        $bookingService = new AppointmentBookingService();
        $appointment = $bookingService->bookAppointment([
            'branch_id' => $branch->id,
            'service_id' => $service->id,
            'provider_id' => $provider->id,
            'appointment_date' => $targetDate,
            'start_time' => '14:00:00',
            'customer_name' => 'Patient to Cancel',
            'customer_phone' => '+880 1711 555555',
        ]);

        $cancelled = $bookingService->cancelAppointment($appointment, 'Personal emergency');

        $this->assertEquals(Appointment::STATUS_CANCELLED, $cancelled->status);
        $this->assertEquals('Personal emergency', $cancelled->cancellation_reason);
        $this->assertNotNull($cancelled->cancelled_at);
        $this->assertEquals(2, $cancelled->statusHistories()->count());
    }
}
