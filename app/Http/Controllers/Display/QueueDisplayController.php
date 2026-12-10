<?php

namespace App\Http\Controllers\Display;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Services\QueueManagementService;
use Illuminate\Http\JsonResponse;
use Illuminate\View\View;

class QueueDisplayController extends Controller
{
    public function __construct(
        protected QueueManagementService $queueService
    ) {}

    /**
     * Fullscreen Public Display Board.
     */
    public function show(Branch $branch): View
    {
        $snapshot = $this->queueService->getLiveQueueSnapshot($branch->id);

        return view('display.board', compact('branch', 'snapshot'));
    }

    /**
     * JSON feed polled by the display board.
     */
    public function data(Branch $branch): JsonResponse
    {
        $snapshot = $this->queueService->getLiveQueueSnapshot($branch->id);

        return response()->json($snapshot);
    }
}
