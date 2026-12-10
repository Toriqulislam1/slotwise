<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\SlotAlreadyBookedException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\CancelCustomerAppointmentRequest;
use App\Http\Requests\Api\StoreCustomerAppointmentRequest;
use App\Http\Resources\AppointmentResource;
use App\Http\Resources\BranchResource;
use App\Http\Resources\QueueTokenResource;
use App\Models\Appointment;
use App\Models\Branch;
use App\Models\QueueToken;
use App\Models\Service;
use App\Models\ServiceProvider;
use App\Services\AppointmentBookingService;
use App\Services\QueueManagementService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;

class CustomerController extends Controller
{
    public function __construct(
        protected AppointmentBookingService $bookingService,
        protected QueueManagementService $queueService,
    ) {}

    public function appointments(Request $request): JsonResponse
    {
        $user = $request->user();
        $timezone = ($user->branch_id
            ? Branch::query()->where('id', $user->branch_id)->value('timezone')
            : Branch::query()->where('is_active', true)->orderBy('id')->value('timezone'))
            ?? config('app.timezone');
        $today = Carbon::now($timezone)->toDateString();

        $upcomingAppointments = Appointment::query()
            ->with(['branch', 'service', 'provider.user', 'queueToken'])
            ->where('customer_id', $user->id)
            ->whereDate('appointment_date', '>=', $today)
            ->whereNotIn('status', [Appointment::STATUS_CANCELLED, Appointment::STATUS_COMPLETED])
            ->orderBy('appointment_date')
            ->orderBy('start_time')
            ->get();

        $pastAppointments = Appointment::query()
            ->with(['branch', 'service', 'provider.user', 'queueToken'])
            ->where('customer_id', $user->id)
            ->where(function ($query) use ($today): void {
                $query->whereDate('appointment_date', '<', $today)
                    ->orWhereIn('status', [Appointment::STATUS_CANCELLED, Appointment::STATUS_COMPLETED]);
            })
            ->orderBy('appointment_date', 'desc')
            ->orderBy('start_time', 'desc')
            ->limit(30)
            ->get();

        $activeTokens = QueueToken::query()
            ->with(['service', 'branch', 'provider.user'])
            ->where(function ($query) use ($user): void {
                $query->where('customer_id', $user->id);

                if (! empty($user->phone)) {
                    $query->orWhere('customer_phone', $user->phone);
                }
            })
            ->whereDate('token_date', '>=', Carbon::now($timezone)->subDay()->toDateString())
            ->whereIn('status', [QueueToken::STATUS_WAITING, QueueToken::STATUS_SERVING])
            ->orderBy('priority')
            ->orderBy('daily_sequence')
            ->get();

        return response()->json([
            'upcoming_appointments' => AppointmentResource::collection($upcomingAppointments)->resolve(),
            'past_appointments' => AppointmentResource::collection($pastAppointments)->resolve(),
            'active_tokens' => QueueTokenResource::collection($activeTokens)->resolve(),
        ]);
    }

    public function bookingOptions(): JsonResponse
    {
        $branches = Branch::query()
            ->where('is_active', true)
            ->with(['services' => fn ($query) => $query->where('services.is_active', true)])
            ->orderBy('id')
            ->get();

        $services = Service::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get()
            ->map(fn (Service $service): array => [
                'id' => $service->id,
                'name' => $service->name,
                'slug' => $service->slug,
                'description' => $service->description,
                'duration_minutes' => $service->duration_minutes,
                'price' => (float) $service->price,
                'token_prefix' => $service->token_prefix,
            ])
            ->values()
            ->all();

        $providers = ServiceProvider::query()
            ->where('is_active', true)
            ->with(['user', 'branches', 'services'])
            ->get()
            ->map(fn (ServiceProvider $provider): array => [
                'id' => $provider->id,
                'name' => $provider->name,
                'specialization' => $provider->specialization,
                'room_number' => $provider->room_number,
                'bio' => $provider->bio,
                'branch_ids' => $provider->branches->pluck('id')->values()->all(),
                'service_ids' => $provider->services->pluck('id')->values()->all(),
            ])
            ->values()
            ->all();

        return response()->json([
            'branches' => BranchResource::collection($branches)->resolve(),
            'services' => $services,
            'providers' => $providers,
        ]);
    }

    public function storeAppointment(StoreCustomerAppointmentRequest $request): JsonResponse
    {
        $user = $request->user();
        $validated = $request->validated();
        $validated['customer_id'] = $user->id;
        $validated['booking_source'] = 'online';

        try {
            $appointment = $this->bookingService->bookAppointment($validated, $user);
            $appointment->load(['branch', 'service', 'provider.user', 'queueToken']);

            return response()->json([
                'message' => "Appointment booked successfully! Your reference code is [{$appointment->reference_code}].",
                'appointment' => (new AppointmentResource($appointment))->resolve(),
            ], 201);
        } catch (SlotAlreadyBookedException $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], 409);
        }
    }

    public function cancelAppointment(
        Appointment $appointment,
        CancelCustomerAppointmentRequest $request,
    ): JsonResponse {
        $user = $request->user();

        if ($appointment->customer_id !== $user->id) {
            return response()->json([
                'message' => 'You are not authorized to cancel this appointment.',
            ], 403);
        }

        try {
            $cancelled = $this->bookingService->cancelAppointment(
                $appointment,
                $request->validated()['cancellation_reason'],
                $user,
            );
            $cancelled->load(['branch', 'service', 'provider.user', 'queueToken']);

            return response()->json([
                'message' => "Appointment [{$cancelled->reference_code}] has been cancelled.",
                'appointment' => (new AppointmentResource($cancelled))->resolve(),
            ]);
        } catch (InvalidArgumentException $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    public function queueTracker(QueueToken $token, Request $request): JsonResponse
    {
        $user = $request->user();
        $ownsToken = $token->customer_id === $user->id
            || (! empty($user->phone) && $token->customer_phone === $user->phone);
        $isStaff = $user->hasAnyRole([
            'Super Admin',
            'Admin',
            'Branch Manager',
            'Receptionist',
            'Service Provider',
        ]);

        if (! $ownsToken && ! $isStaff) {
            return response()->json([
                'message' => 'You are not authorized to track this queue token.',
            ], 403);
        }

        $token->load(['branch', 'service', 'provider.user']);
        $snapshot = $this->queueService->getLiveQueueSnapshot($token->branch_id);

        $tokensAhead = 0;
        if ($token->status === QueueToken::STATUS_WAITING && $token->token_date) {
            $tokensAhead = QueueToken::query()
                ->where('branch_id', $token->branch_id)
                ->whereDate('token_date', $token->token_date->toDateString())
                ->where('status', QueueToken::STATUS_WAITING)
                ->where(function ($query) use ($token): void {
                    $query->where('priority', '<', $token->priority)
                        ->orWhere(function ($samePriority) use ($token): void {
                            $samePriority->where('priority', $token->priority)
                                ->where('daily_sequence', '<', $token->daily_sequence);
                        });
                })
                ->count();
        }

        $durationMinutes = $token->service?->duration_minutes ?? 15;
        $estimatedWaitMinutes = $token->status === QueueToken::STATUS_WAITING
            ? max(5, $tokensAhead * $durationMinutes)
            : 0;

        return response()->json([
            'token' => (new QueueTokenResource($token))->resolve(),
            'tokens_ahead' => $tokensAhead,
            'estimated_wait_minutes' => $estimatedWaitMinutes,
            'branch_snapshot' => [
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
        ]);
    }
}
