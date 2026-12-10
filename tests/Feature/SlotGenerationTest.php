<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Branch;
use App\Models\Service;
use App\Models\ServiceProvider;
use App\Services\SlotGenerationService;
use Carbon\Carbon;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SlotGenerationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_slots_generated_for_working_day(): void
    {
        $branch = Branch::first();
        $service = Service::first();

        // Find next Monday
        $nextMonday = Carbon::now()->next(Carbon::MONDAY)->toDateString();

        $slotService = new SlotGenerationService();
        $result = $slotService->getAvailableSlots($branch->id, $service->id, $nextMonday);

        $this->assertTrue($result['success']);
        $this->assertGreaterThan(0, $result['total_slots']);
        $this->assertGreaterThan(0, $result['available_slots_count']);

        // Assert 09:00 slot exists
        $firstSlot = $result['slots'][0];
        $this->assertEquals('09:00', $firstSlot['start_time']);
        $this->assertEquals('09:15', $firstSlot['end_time']);
        $this->assertTrue($firstSlot['available']);
    }

    public function test_slots_unavailable_on_closed_day(): void
    {
        $branch = Branch::first();
        $service = Service::first();

        // Branch 1 is closed on Sunday
        $nextSunday = Carbon::now()->next(Carbon::SUNDAY)->toDateString();

        $slotService = new SlotGenerationService();
        $result = $slotService->getAvailableSlots($branch->id, $service->id, $nextSunday);

        $this->assertTrue($result['success']);
        $this->assertCount(0, $result['slots']);
        $this->assertStringContainsString('closed', strtolower($result['message']));
    }

    public function test_break_time_is_unavailable(): void
    {
        $branch = Branch::first();
        $service = Service::where('slug', 'cardiology-specialist-consultation')->first();
        $provider = ServiceProvider::whereHas('services', fn($q) => $q->where('services.id', $service->id))->first();

        // Next Tuesday (Doctor 1 works 09:00-17:00 with lunch break 13:00-14:00)
        $nextTuesday = Carbon::now()->next(Carbon::TUESDAY)->toDateString();

        $slotService = new SlotGenerationService();
        $result = $slotService->getAvailableSlots($branch->id, $service->id, $nextTuesday, $provider->id);

        $this->assertTrue($result['success']);

        // Check slots between 13:00 and 14:00 are unavailable
        $breakSlots = array_filter($result['slots'], function ($slot) {
            return $slot['start_time'] >= '13:00' && $slot['start_time'] < '14:00';
        });

        foreach ($breakSlots as $slot) {
            $this->assertFalse($slot['available'], "Slot at {$slot['start_time']} should be unavailable during provider lunch break.");
        }
    }

    public function test_booked_appointment_makes_slot_immediately_unavailable(): void
    {
        $branch = Branch::first();
        $service = Service::where('slug', 'cardiology-specialist-consultation')->first();
        $provider = ServiceProvider::whereHas('services', fn($q) => $q->where('services.id', $service->id))->first();
        $nextWednesday = Carbon::now()->next(Carbon::WEDNESDAY)->toDateString();

        $slotService = new SlotGenerationService();

        // Initial check: 09:20 slot is available
        $initial = $slotService->getAvailableSlots($branch->id, $service->id, $nextWednesday, $provider->id);
        $slot0920 = collect($initial['slots'])->firstWhere('start_time', '09:15');
        if ($slot0920) {
            $this->assertTrue($slot0920['available']);
        }

        // Now book an appointment at 09:15 to 09:35 for this provider
        Appointment::create([
            'reference_code' => 'TEST-0915-BOOKING',
            'branch_id' => $branch->id,
            'service_id' => $service->id,
            'provider_id' => $provider->id,
            'customer_name' => 'Test Patient',
            'customer_phone' => '+880 1700 000000',
            'appointment_date' => $nextWednesday,
            'start_time' => '09:15:00',
            'end_time' => '09:35:00',
            'duration_minutes' => 20,
            'status' => Appointment::STATUS_CONFIRMED,
        ]);

        // Re-generate slots: 09:15 slot MUST now be unavailable!
        $afterBooking = $slotService->getAvailableSlots($branch->id, $service->id, $nextWednesday, $provider->id);
        $slotAfter = collect($afterBooking['slots'])->firstWhere('start_time', '09:15');

        $this->assertNotNull($slotAfter);
        $this->assertFalse($slotAfter['available'], 'Booked slot at 09:15 must immediately become unavailable!');
    }
}
