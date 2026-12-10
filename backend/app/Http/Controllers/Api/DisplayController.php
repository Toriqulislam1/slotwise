<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\BranchResource;
use App\Http\Resources\QueueTokenResource;
use App\Models\Branch;
use App\Services\QueueManagementService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;

class DisplayController extends Controller
{
    public function __construct(
        protected QueueManagementService $queueService,
    ) {}

    public function branches(): JsonResponse
    {
        $branches = Branch::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        return response()->json([
            'branches' => BranchResource::collection($branches)->resolve(),
        ]);
    }

    public function show(Branch $branch): JsonResponse
    {
        if (! $branch->is_active) {
            return response()->json([
                'message' => 'Branch is not active.',
            ], 404);
        }

        $snapshot = $this->queueService->getLiveQueueSnapshot($branch->id);
        $branchNow = Carbon::now($branch->timezone);

        return response()->json([
            'branch' => (new BranchResource($branch))->resolve(),
            'date' => $snapshot['date'],
            'formatted_date' => $branchNow->format('l, F d, Y'),
            'current_time' => $branchNow->format('h:i:s A'),
            'serving' => QueueTokenResource::collection($snapshot['serving'])->resolve(),
            'waiting' => QueueTokenResource::collection($snapshot['waiting'])->resolve(),
            'serving_count' => $snapshot['serving_count'],
            'waiting_count' => $snapshot['waiting_count'],
            'completed_count' => $snapshot['completed_count'],
            'average_wait_time_minutes' => $snapshot['average_wait_time_minutes'],
        ]);
    }
}
