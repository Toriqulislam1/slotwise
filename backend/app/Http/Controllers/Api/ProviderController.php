<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\AppointmentResource;
use App\Http\Resources\BranchResource;
use App\Http\Resources\QueueTokenResource;
use App\Models\Appointment;
use App\Models\Branch;
use App\Models\QueueToken;
use App\Models\ServiceProvider;
use App\Services\QueueManagementService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProviderController extends Controller
{
    public function __construct(
        protected QueueManagementService $queueService,
    ) {}

    public function queue(Request $request): JsonResponse
    {
        [$provider, $canSwitchProvider] = $this->resolveProvider($request);

        if (! $provider) {
            return response()->json([
                'message' => 'User is not configured as a service provider.',
            ], 403);
        }

        $provider->load(['user', 'branches', 'services']);
        $branch = $provider->branches->firstWhere('pivot.is_primary', true)
            ?? $provider->branches->first()
            ?? $request->user()->branch
            ?? Branch::query()->where('is_active', true)->first();

        if (! $branch) {
            return response()->json([
                'message' => 'No active branch configured for this provider.',
            ], 404);
        }

        $branchNow = Carbon::now($branch->timezone);
        $today = $branchNow->toDateString();
        $room = $provider->room_number ?: "Room #{$provider->id}";

        $todayAppointments = Appointment::query()
            ->with(['branch', 'service', 'provider.user', 'queueToken'])
            ->where('provider_id', $provider->id)
            ->whereDate('appointment_date', $today)
            ->orderBy('start_time')
            ->get();

        $currentlyServing = QueueToken::query()
            ->with(['branch', 'service', 'provider.user', 'appointment'])
            ->where('branch_id', $branch->id)
            ->whereDate('token_date', $today)
            ->where('counter_number', $room)
            ->where('status', QueueToken::STATUS_SERVING)
            ->first();

        $serviceIds = $provider->services->pluck('id')->all();

        $waitingTokens = QueueToken::query()
            ->with(['branch', 'service', 'provider.user'])
            ->where('branch_id', $branch->id)
            ->whereDate('token_date', $today)
            ->where('status', QueueToken::STATUS_WAITING)
            ->whereIn('service_id', $serviceIds)
            ->where(function ($query) use ($provider): void {
                $query->where('provider_id', $provider->id)
                    ->orWhereNull('provider_id');
            })
            ->orderBy('priority')
            ->orderBy('daily_sequence')
            ->get();

        $availableProviders = $canSwitchProvider
            ? ServiceProvider::query()
                ->where('is_active', true)
                ->with('user')
                ->get()
                ->map(fn (ServiceProvider $item): array => [
                    'id' => $item->id,
                    'name' => $item->name,
                    'specialization' => $item->specialization,
                    'room_number' => $item->room_number,
                ])
                ->values()
                ->all()
            : [];

        return response()->json([
            'provider' => [
                'id' => $provider->id,
                'name' => $provider->name,
                'specialization' => $provider->specialization,
                'room_number' => $room,
                'bio' => $provider->bio,
            ],
            'can_switch_provider' => $canSwitchProvider,
            'providers' => $availableProviders,
            'branch' => (new BranchResource($branch))->resolve(),
            'today' => $today,
            'formatted_date' => $branchNow->format('l, F d, Y'),
            'currently_serving' => $currentlyServing
                ? (new QueueTokenResource($currentlyServing))->resolve()
                : null,
            'waiting_tokens' => QueueTokenResource::collection($waitingTokens)->resolve(),
            'today_appointments' => AppointmentResource::collection($todayAppointments)->resolve(),
        ]);
    }

    public function callNext(Request $request): JsonResponse
    {
        [$provider] = $this->resolveProvider($request);

        if (! $provider) {
            return response()->json([
                'message' => 'User is not configured as a service provider.',
            ], 403);
        }

        $provider->load(['branches', 'services']);
        $branch = $provider->branches->firstWhere('pivot.is_primary', true)
            ?? $provider->branches->first()
            ?? $request->user()->branch
            ?? Branch::query()->where('is_active', true)->first();

        if (! $branch) {
            return response()->json([
                'message' => 'No active branch configured for this provider.',
            ], 404);
        }

        $room = $provider->room_number ?: "Room #{$provider->id}";
        $serviceIds = $provider->services->pluck('id')->all();

        $called = $this->queueService->callNext(
            $branch->id,
            $room,
            null,
            $provider->id,
            $request->user(),
            $serviceIds,
        );

        if (! $called) {
            return response()->json([
                'message' => 'No waiting patients found for your services right now.',
            ], 404);
        }

        $called->load(['branch', 'service', 'provider.user', 'appointment']);

        return response()->json([
            'message' => "Patient {$called->customer_name} (Token {$called->token_number}) called into {$room}.",
            'token' => (new QueueTokenResource($called))->resolve(),
        ]);
    }

    public function complete(QueueToken $token, Request $request): JsonResponse
    {
        [$provider] = $this->resolveProvider($request);

        if (! $provider) {
            return response()->json([
                'message' => 'User is not configured as a service provider.',
            ], 403);
        }

        $completed = $this->queueService->completeToken($token, $request->user());
        $completed->load(['branch', 'service', 'provider.user', 'appointment']);

        return response()->json([
            'message' => "Consultation for Token [{$completed->token_number}] marked as completed.",
            'token' => (new QueueTokenResource($completed))->resolve(),
        ]);
    }

    /**
     * @return array{0: ?ServiceProvider, 1: bool}
     */
    protected function resolveProvider(Request $request): array
    {
        $user = $request->user();
        $ownProvider = $user->serviceProvider;

        if ($ownProvider) {
            return [$ownProvider, false];
        }

        if ($user->hasAnyRole(['Super Admin', 'Admin'])) {
            $requestedId = $request->integer('provider_id');
            $provider = $requestedId > 0
                ? ServiceProvider::query()->where('is_active', true)->find($requestedId)
                : ServiceProvider::query()->where('is_active', true)->first();

            return [$provider, true];
        }

        return [null, false];
    }
}
