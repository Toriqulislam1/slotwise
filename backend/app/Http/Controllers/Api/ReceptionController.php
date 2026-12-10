<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\ReceptionCallNextRequest;
use App\Http\Requests\Api\StoreWalkInRequest;
use App\Http\Requests\Api\TransferTokenRequest;
use App\Http\Resources\AppointmentResource;
use App\Http\Resources\BranchResource;
use App\Http\Resources\QueueTokenResource;
use App\Models\Appointment;
use App\Models\Branch;
use App\Models\QueueToken;
use App\Models\Service;
use App\Models\ServiceProvider;
use App\Services\QueueManagementService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class ReceptionController extends Controller
{
    public function __construct(
        protected QueueManagementService $queueService,
    ) {}

    public function desk(Request $request): JsonResponse
    {
        $user = $request->user();
        $canSwitchBranch = $user->hasAnyRole(['Super Admin', 'Admin']) || ! $user->branch_id;

        $requestedBranchId = $request->integer('branch_id');
        if ($canSwitchBranch && $requestedBranchId > 0) {
            $branchId = $requestedBranchId;
        } elseif ($user->branch_id) {
            $branchId = $user->branch_id;
        } else {
            $branchId = Branch::query()->where('is_active', true)->value('id');
        }

        if (! $branchId) {
            return response()->json([
                'message' => 'No active branch found.',
            ], 404);
        }

        $branch = Branch::query()->findOrFail($branchId);
        $branchNow = Carbon::now($branch->timezone);
        $today = $branchNow->toDateString();
        $search = trim((string) $request->input('search', ''));

        $appointmentsQuery = Appointment::query()
            ->with(['branch', 'service', 'provider.user', 'queueToken'])
            ->where('branch_id', $branch->id)
            ->whereDate('appointment_date', $today);

        if ($search !== '') {
            $appointmentsQuery->where(function ($query) use ($search): void {
                $query->where('reference_code', 'like', "%{$search}%")
                    ->orWhere('customer_name', 'like', "%{$search}%")
                    ->orWhere('customer_phone', 'like', "%{$search}%");
            });
        }

        $todayAppointments = $appointmentsQuery
            ->orderBy('start_time')
            ->get();

        $snapshot = $this->queueService->getLiveQueueSnapshot($branch->id);

        $branches = Branch::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        $services = Service::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get()
            ->map(fn (Service $service): array => [
                'id' => $service->id,
                'name' => $service->name,
                'duration_minutes' => $service->duration_minutes,
                'price' => (float) $service->price,
                'token_prefix' => $service->token_prefix,
            ])
            ->values()
            ->all();

        $providers = ServiceProvider::query()
            ->where('is_active', true)
            ->with(['user', 'branches', 'services'])
            ->get();

        $providerRooms = $providers
            ->filter(fn (ServiceProvider $provider): bool => $provider->branches->contains('id', $branch->id))
            ->pluck('room_number')
            ->filter()
            ->unique()
            ->values()
            ->all();

        $counters = array_values(array_unique(array_merge(
            ['Counter 1', 'Counter 2'],
            $providerRooms,
        )));

        $providerPayload = $providers
            ->map(fn (ServiceProvider $provider): array => [
                'id' => $provider->id,
                'name' => $provider->name,
                'specialization' => $provider->specialization,
                'room_number' => $provider->room_number,
                'branch_ids' => $provider->branches->pluck('id')->values()->all(),
                'service_ids' => $provider->services->pluck('id')->values()->all(),
            ])
            ->values()
            ->all();

        return response()->json([
            'branch' => (new BranchResource($branch))->resolve(),
            'can_switch_branch' => $canSwitchBranch,
            'branches' => BranchResource::collection($branches)->resolve(),
            'today' => $today,
            'formatted_date' => $branchNow->format('l, F d, Y'),
            'search' => $search,
            'today_appointments' => AppointmentResource::collection($todayAppointments)->resolve(),
            'queue_snapshot' => [
                'branch_id' => $snapshot['branch_id'],
                'branch_name' => $snapshot['branch_name'],
                'date' => $snapshot['date'],
                'serving' => QueueTokenResource::collection($snapshot['serving'])->resolve(),
                'waiting' => QueueTokenResource::collection($snapshot['waiting'])->resolve(),
                'serving_count' => $snapshot['serving_count'],
                'waiting_count' => $snapshot['waiting_count'],
                'completed_count' => $snapshot['completed_count'],
                'average_wait_time_minutes' => $snapshot['average_wait_time_minutes'],
            ],
            'services' => $services,
            'providers' => $providerPayload,
            'counters' => $counters,
        ]);
    }

    public function storeWalkIn(StoreWalkInRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $token = $this->queueService->generateTokenForWalkIn(
            (int) $validated['branch_id'],
            (int) $validated['service_id'],
            $validated['customer_name'],
            $validated['customer_phone'] ?? null,
            ! empty($validated['provider_id']) ? (int) $validated['provider_id'] : null,
            $request->user(),
        );

        $token->load(['branch', 'service', 'provider.user']);

        return response()->json([
            'message' => "Walk-in token [{$token->token_number}] issued for {$token->customer_name}.",
            'token' => (new QueueTokenResource($token))->resolve(),
        ], 201);
    }

    public function checkIn(Appointment $appointment, Request $request): JsonResponse
    {
        try {
            $token = $this->queueService->generateTokenForAppointment($appointment, $request->user());
            $token->load(['branch', 'service', 'provider.user', 'appointment']);

            return response()->json([
                'message' => "Customer checked in! Queue token [{$token->token_number}] issued.",
                'token' => (new QueueTokenResource($token))->resolve(),
            ], 201);
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    public function callNext(ReceptionCallNextRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $calledToken = $this->queueService->callNext(
            (int) $validated['branch_id'],
            $validated['counter_number'],
            ! empty($validated['service_id']) ? (int) $validated['service_id'] : null,
            null,
            $request->user(),
        );

        if (! $calledToken) {
            return response()->json([
                'message' => 'No customers currently waiting in this queue.',
            ], 404);
        }

        $calledToken->load(['branch', 'service', 'provider.user', 'appointment']);

        return response()->json([
            'message' => "Called Token [{$calledToken->token_number}] ({$calledToken->customer_name}) to {$validated['counter_number']}.",
            'token' => (new QueueTokenResource($calledToken))->resolve(),
        ]);
    }

    public function skip(QueueToken $token, Request $request): JsonResponse
    {
        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        $skipped = $this->queueService->skipToken(
            $token,
            $validated['reason'] ?? 'Absent at counter call',
            $request->user(),
        );

        $skipped->load(['branch', 'service', 'provider.user']);

        return response()->json([
            'message' => "Token [{$skipped->token_number}] marked as skipped.",
            'token' => (new QueueTokenResource($skipped))->resolve(),
        ]);
    }

    public function recall(QueueToken $token, Request $request): JsonResponse
    {
        $recalled = $this->queueService->recallToken($token, $request->user());
        $recalled->load(['branch', 'service', 'provider.user']);

        return response()->json([
            'message' => "Token [{$recalled->token_number}] recalled (Attempt #{$recalled->recall_count}).",
            'token' => (new QueueTokenResource($recalled))->resolve(),
        ]);
    }

    public function complete(QueueToken $token, Request $request): JsonResponse
    {
        $completed = $this->queueService->completeToken($token, $request->user());
        $completed->load(['branch', 'service', 'provider.user']);

        return response()->json([
            'message' => "Token [{$completed->token_number}] marked as completed.",
            'token' => (new QueueTokenResource($completed))->resolve(),
        ]);
    }

    public function transfer(QueueToken $token, TransferTokenRequest $request): JsonResponse
    {
        $transferred = $this->queueService->transferToken(
            $token,
            (int) $request->validated()['new_service_id'],
            $request->user(),
        );

        $transferred->load(['branch', 'service', 'provider.user']);

        return response()->json([
            'message' => "Token [{$transferred->token_number}] transferred to {$transferred->service->name}.",
            'token' => (new QueueTokenResource($transferred))->resolve(),
        ]);
    }
}
