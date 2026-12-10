<?php

namespace Tests\Feature\Api;

use App\Models\Branch;
use App\Models\Service;
use App\Services\QueueManagementService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DisplayControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
    }

    public function test_public_branches_endpoint_lists_only_active_branches(): void
    {
        Branch::query()->create([
            'name' => 'Archived Clinic',
            'code' => 'ARC-01',
            'city' => 'Sylhet',
            'timezone' => 'Asia/Dhaka',
            'slot_interval_minutes' => 15,
            'is_active' => false,
        ]);

        $response = $this->getJson('/api/v1/branches');

        $response->assertOk()
            ->assertJsonCount(2, 'branches')
            ->assertJsonMissing(['code' => 'ARC-01']);
    }

    public function test_public_display_endpoint_returns_live_serving_and_waiting_snapshot(): void
    {
        $branch = Branch::query()->where('code', 'DHK-01')->firstOrFail();
        $service = Service::query()->where('slug', 'general-medical-consultation')->firstOrFail();
        $queueService = new QueueManagementService;

        $firstToken = $queueService->generateTokenForWalkIn(
            $branch->id,
            $service->id,
            'First Patient',
            '+8801711111111',
        );
        $secondToken = $queueService->generateTokenForWalkIn(
            $branch->id,
            $service->id,
            'Second Patient',
            '+8801722222222',
        );
        $queueService->callNext($branch->id, 'Counter 1', $service->id);

        $response = $this->getJson("/api/v1/display/{$branch->id}");

        $response->assertOk()
            ->assertJsonPath('branch.id', $branch->id)
            ->assertJsonPath('branch.code', 'DHK-01')
            ->assertJsonPath('serving_count', 1)
            ->assertJsonPath('waiting_count', 1)
            ->assertJsonPath('completed_count', 0)
            ->assertJsonPath('serving.0.token_number', $firstToken->token_number)
            ->assertJsonPath('serving.0.counter_number', 'Counter 1')
            ->assertJsonPath('waiting.0.token_number', $secondToken->token_number)
            ->assertJsonPath('waiting.0.priority_label', 'Walk-In');
    }

    public function test_public_display_endpoint_returns_404_for_inactive_branch(): void
    {
        $inactiveBranch = Branch::query()->create([
            'name' => 'Closed Facility',
            'code' => 'CLS-01',
            'city' => 'Khulna',
            'timezone' => 'Asia/Dhaka',
            'slot_interval_minutes' => 15,
            'is_active' => false,
        ]);

        $response = $this->getJson("/api/v1/display/{$inactiveBranch->id}");

        $response->assertNotFound()
            ->assertExactJson([
                'message' => 'Branch is not active.',
            ]);
    }
}
