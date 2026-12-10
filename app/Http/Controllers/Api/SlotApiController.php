<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\SlotGenerationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SlotApiController extends Controller
{
    public function __construct(
        protected SlotGenerationService $slotService
    ) {}

    public function getSlots(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'service_id' => ['required', 'integer', 'exists:services,id'],
            'date' => ['required', 'date_format:Y-m-d'],
            'provider_id' => ['nullable', 'integer', 'exists:service_providers,id'],
        ]);

        $slotsData = $this->slotService->getAvailableSlots(
            (int) $validated['branch_id'],
            (int) $validated['service_id'],
            $validated['date'],
            ! empty($validated['provider_id']) ? (int) $validated['provider_id'] : null
        );

        return response()->json($slotsData);
    }
}
