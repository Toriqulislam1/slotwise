<?php

namespace Tests\Feature\Api;

use App\Models\Appointment;
use App\Models\Branch;
use App\Models\Service;
use App\Models\ServiceProvider;
use App\Models\User;
use App\Services\QueueManagementService;
use Carbon\Carbon;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
    }

    public function test_non_admin_roles_cannot_access_admin_endpoints_returns_403(): void
    {
        $customer = User::query()->where('email', 'customer@slotwise.com')->firstOrFail();
        Sanctum::actingAs($customer);

        $this->getJson('/api/v1/admin/dashboard')->assertForbidden();
        $this->getJson('/api/v1/admin/reports')->assertForbidden();
        $this->get('/api/v1/admin/reports/export')->assertForbidden();
    }

    public function test_super_admin_can_fetch_dashboard_kpis_and_breakdowns(): void
    {
        $superAdmin = User::query()->where('email', 'superadmin@slotwise.com')->firstOrFail();
        $branch = Branch::query()->where('code', 'DHK-01')->firstOrFail();
        $service = Service::query()->where('slug', 'general-medical-consultation')->firstOrFail();
        $provider = ServiceProvider::query()->firstOrFail();
        $today = Carbon::now($branch->timezone)->toDateString();

        Appointment::query()->create([
            'reference_code' => 'APT-DASH-001',
            'branch_id' => $branch->id,
            'service_id' => $service->id,
            'provider_id' => $provider->id,
            'customer_name' => 'Dashboard Patient',
            'customer_phone' => '+8801711000009',
            'appointment_date' => $today,
            'start_time' => '10:00:00',
            'end_time' => '10:15:00',
            'duration_minutes' => 15,
            'status' => Appointment::STATUS_CONFIRMED,
        ]);

        (new QueueManagementService)->generateTokenForWalkIn(
            $branch->id,
            $service->id,
            'Lobby Guest',
            '+8801711000010',
        );

        Sanctum::actingAs($superAdmin);

        $response = $this->getJson('/api/v1/admin/dashboard');

        $response->assertOk()
            ->assertJsonPath('can_switch_branch', true)
            ->assertJsonPath('kpis.total_appointments', 1)
            ->assertJsonPath('kpis.today_appointments', 1)
            ->assertJsonPath('kpis.confirmed_appointments', 1)
            ->assertJsonPath('kpis.currently_waiting', 1)
            ->assertJsonPath('kpis.total_customers', 2)
            ->assertJsonCount(2, 'branch_stats')
            ->assertJsonCount(1, 'recent_appointments')
            ->assertJsonPath('recent_appointments.0.reference_code', 'APT-DASH-001');
    }

    public function test_branch_manager_dashboard_is_scoped_to_assigned_branch(): void
    {
        $manager = User::query()->where('email', 'manager@slotwise.com')->firstOrFail();
        $dhakaBranch = Branch::query()->where('code', 'DHK-01')->firstOrFail();
        $ctgBranch = Branch::query()->where('code', 'CTG-01')->firstOrFail();
        $service = Service::query()->firstOrFail();
        $today = Carbon::now($dhakaBranch->timezone)->toDateString();

        Appointment::query()->create([
            'reference_code' => 'APT-CTG-ONLY',
            'branch_id' => $ctgBranch->id,
            'service_id' => $service->id,
            'customer_name' => 'Chittagong Patient',
            'customer_phone' => '+8801711000011',
            'appointment_date' => $today,
            'start_time' => '11:00:00',
            'end_time' => '11:15:00',
            'duration_minutes' => 15,
            'status' => Appointment::STATUS_CONFIRMED,
        ]);

        Sanctum::actingAs($manager);

        $response = $this->getJson("/api/v1/admin/dashboard?branch_id={$ctgBranch->id}");

        $response->assertOk()
            ->assertJsonPath('can_switch_branch', false)
            ->assertJsonPath('selected_branch_id', $dhakaBranch->id)
            ->assertJsonPath('kpis.total_appointments', 0);
    }

    public function test_admin_can_filter_reports_and_export_csv(): void
    {
        $admin = User::query()->where('email', 'admin@slotwise.com')->firstOrFail();
        $branch = Branch::query()->where('code', 'DHK-01')->firstOrFail();
        $service = Service::query()->where('slug', 'general-medical-consultation')->firstOrFail();
        $provider = ServiceProvider::query()->firstOrFail();
        $today = Carbon::now($branch->timezone)->toDateString();

        Appointment::query()->create([
            'reference_code' => 'APT-RPT-COMP',
            'branch_id' => $branch->id,
            'service_id' => $service->id,
            'provider_id' => $provider->id,
            'customer_name' => 'Completed Patient',
            'customer_phone' => '+8801711111001',
            'appointment_date' => $today,
            'start_time' => '09:00:00',
            'end_time' => '09:15:00',
            'duration_minutes' => 15,
            'status' => Appointment::STATUS_COMPLETED,
            'booking_source' => 'online',
        ]);

        Appointment::query()->create([
            'reference_code' => 'APT-RPT-CANC',
            'branch_id' => $branch->id,
            'service_id' => $service->id,
            'provider_id' => $provider->id,
            'customer_name' => 'Cancelled Patient',
            'customer_phone' => '+8801711111002',
            'appointment_date' => $today,
            'start_time' => '09:30:00',
            'end_time' => '09:45:00',
            'duration_minutes' => 15,
            'status' => Appointment::STATUS_CANCELLED,
            'booking_source' => 'online',
        ]);

        Sanctum::actingAs($admin);

        $reportResponse = $this->getJson(
            "/api/v1/admin/reports?start_date={$today}&end_date={$today}&status=completed",
        );

        $reportResponse->assertOk()
            ->assertJsonPath('kpis.total_count', 1)
            ->assertJsonPath('kpis.completed_count', 1)
            ->assertJsonPath('kpis.completion_rate', 100)
            ->assertJsonCount(1, 'appointments')
            ->assertJsonPath('appointments.0.reference_code', 'APT-RPT-COMP')
            ->assertJsonPath('pagination.total', 1);

        $csvResponse = $this->get(
            "/api/v1/admin/reports/export?start_date={$today}&end_date={$today}&status=completed",
        );

        $csvResponse->assertOk()
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8');

        $csvContent = $csvResponse->streamedContent();
        $this->assertStringContainsString('Reference Code', $csvContent);
        $this->assertStringContainsString('APT-RPT-COMP', $csvContent);
        $this->assertStringNotContainsString('APT-RPT-CANC', $csvContent);
    }
}
