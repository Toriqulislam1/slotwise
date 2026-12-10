<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\AppointmentResource;
use App\Http\Resources\BranchResource;
use App\Models\Appointment;
use App\Models\Branch;
use App\Models\QueueToken;
use App\Models\Service;
use App\Models\ServiceProvider;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminController extends Controller
{
    public function dashboard(Request $request): JsonResponse
    {
        $user = $request->user();
        $canSwitchBranch = $user->hasAnyRole(['Super Admin', 'Admin']) || ! $user->branch_id;
        $requestedBranchId = $request->integer('branch_id');

        $selectedBranchId = $canSwitchBranch
            ? ($requestedBranchId > 0 ? $requestedBranchId : null)
            : $user->branch_id;

        $timezone = ($selectedBranchId
            ? Branch::query()->where('id', $selectedBranchId)->value('timezone')
            : Branch::query()->where('is_active', true)->value('timezone')) ?? config('app.timezone');

        $today = Carbon::now($timezone)->toDateString();

        $aptQuery = Appointment::query();
        $queueQuery = QueueToken::query()->whereDate('token_date', $today);

        if ($selectedBranchId) {
            $aptQuery->where('branch_id', $selectedBranchId);
            $queueQuery->where('branch_id', $selectedBranchId);
        }

        $totalAppointments = (clone $aptQuery)->count();
        $todayAppointments = (clone $aptQuery)->whereDate('appointment_date', $today)->count();
        $confirmedAppointments = (clone $aptQuery)->where('status', Appointment::STATUS_CONFIRMED)->count();
        $completedAppointments = (clone $aptQuery)->where('status', Appointment::STATUS_COMPLETED)->count();
        $cancelledAppointments = (clone $aptQuery)->where('status', Appointment::STATUS_CANCELLED)->count();
        $totalCustomers = User::role('Customer')->count();

        $currentlyWaiting = (clone $queueQuery)->where('status', QueueToken::STATUS_WAITING)->count();
        $currentlyServing = (clone $queueQuery)->where('status', QueueToken::STATUS_SERVING)->count();

        $branchStatsQuery = Branch::query()
            ->where('is_active', true)
            ->withCount([
                'appointments as total_appointments',
                'appointments as today_appointments' => fn (Builder $query) => $query->whereDate('appointment_date', $today),
                'queueTokens as waiting_tokens' => fn (Builder $query) => $query
                    ->whereDate('token_date', $today)
                    ->where('status', QueueToken::STATUS_WAITING),
            ])
            ->orderBy('name');

        if ($selectedBranchId) {
            $branchStatsQuery->where('id', $selectedBranchId);
        }

        $branchStats = $branchStatsQuery
            ->get()
            ->map(fn (Branch $branch): array => [
                'id' => $branch->id,
                'name' => $branch->name,
                'code' => $branch->code,
                'city' => $branch->city,
                'timezone' => $branch->timezone,
                'today_appointments' => (int) $branch->today_appointments,
                'waiting_tokens' => (int) $branch->waiting_tokens,
                'total_appointments' => (int) $branch->total_appointments,
            ])
            ->values()
            ->all();

        $serviceStats = Service::query()
            ->withCount([
                'appointments as appointments_count' => function (Builder $query) use ($selectedBranchId): void {
                    if ($selectedBranchId) {
                        $query->where('branch_id', $selectedBranchId);
                    }
                },
            ])
            ->orderByDesc('appointments_count')
            ->limit(5)
            ->get()
            ->map(fn (Service $service): array => [
                'id' => $service->id,
                'name' => $service->name,
                'appointments_count' => (int) $service->appointments_count,
            ])
            ->values()
            ->all();

        $providerStatsQuery = ServiceProvider::query()
            ->where('is_active', true)
            ->with('user')
            ->withCount([
                'appointments as total_appointments' => function (Builder $query) use ($selectedBranchId): void {
                    if ($selectedBranchId) {
                        $query->where('branch_id', $selectedBranchId);
                    }
                },
                'appointments as completed_appointments' => function (Builder $query) use ($selectedBranchId): void {
                    $query->where('status', Appointment::STATUS_COMPLETED);
                    if ($selectedBranchId) {
                        $query->where('branch_id', $selectedBranchId);
                    }
                },
            ]);

        if ($selectedBranchId) {
            $providerStatsQuery->whereHas('branches', fn (Builder $query) => $query->where('branches.id', $selectedBranchId));
        }

        $providerStats = $providerStatsQuery
            ->get()
            ->map(fn (ServiceProvider $provider): array => [
                'id' => $provider->id,
                'name' => $provider->name,
                'specialization' => $provider->specialization,
                'room_number' => $provider->room_number,
                'total_appointments' => (int) $provider->total_appointments,
                'completed_appointments' => (int) $provider->completed_appointments,
            ])
            ->values()
            ->all();

        $recentAppointments = (clone $aptQuery)
            ->with(['branch', 'service', 'provider.user', 'queueToken'])
            ->orderByDesc('created_at')
            ->limit(8)
            ->get();

        $branches = Branch::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        return response()->json([
            'can_switch_branch' => $canSwitchBranch,
            'selected_branch_id' => $selectedBranchId,
            'branches' => BranchResource::collection($branches)->resolve(),
            'kpis' => [
                'total_appointments' => $totalAppointments,
                'today_appointments' => $todayAppointments,
                'confirmed_appointments' => $confirmedAppointments,
                'completed_appointments' => $completedAppointments,
                'cancelled_appointments' => $cancelledAppointments,
                'total_customers' => $totalCustomers,
                'currently_waiting' => $currentlyWaiting,
                'currently_serving' => $currentlyServing,
            ],
            'branch_stats' => $branchStats,
            'service_stats' => $serviceStats,
            'provider_stats' => $providerStats,
            'recent_appointments' => AppointmentResource::collection($recentAppointments)->resolve(),
        ]);
    }

    public function reports(Request $request): JsonResponse
    {
        [$query, $filters, $canSwitchBranch] = $this->buildReportQuery($request);

        $perPage = min(max($request->integer('per_page', 15), 5), 50);
        $appointments = (clone $query)
            ->orderByDesc('appointment_date')
            ->orderByDesc('start_time')
            ->paginate($perPage);

        $totalCount = (clone $query)->count();
        $completedCount = (clone $query)->where('status', Appointment::STATUS_COMPLETED)->count();
        $cancelledCount = (clone $query)->where('status', Appointment::STATUS_CANCELLED)->count();
        $noShowCount = (clone $query)->where('status', Appointment::STATUS_NO_SHOW)->count();

        $completionRate = $totalCount > 0 ? round(($completedCount / $totalCount) * 100, 1) : 0.0;
        $lossRate = $totalCount > 0 ? round((($cancelledCount + $noShowCount) / $totalCount) * 100, 1) : 0.0;

        $queueAvgWait = (int) QueueToken::query()
            ->whereDate('token_date', '>=', $filters['start_date'])
            ->whereDate('token_date', '<=', $filters['end_date'])
            ->when($filters['branch_id'], fn (Builder $q) => $q->where('branch_id', $filters['branch_id']))
            ->whereNotNull('wait_time_minutes')
            ->avg('wait_time_minutes');

        $queueAvgService = (int) QueueToken::query()
            ->whereDate('token_date', '>=', $filters['start_date'])
            ->whereDate('token_date', '<=', $filters['end_date'])
            ->when($filters['branch_id'], fn (Builder $q) => $q->where('branch_id', $filters['branch_id']))
            ->whereNotNull('service_time_minutes')
            ->avg('service_time_minutes');

        $branches = Branch::query()->where('is_active', true)->orderBy('name')->get();
        $services = Service::query()->where('is_active', true)->orderBy('name')->get();
        $providers = ServiceProvider::query()->where('is_active', true)->with('user')->get();

        return response()->json([
            'can_switch_branch' => $canSwitchBranch,
            'filters' => $filters,
            'kpis' => [
                'total_count' => $totalCount,
                'completed_count' => $completedCount,
                'cancelled_count' => $cancelledCount,
                'no_show_count' => $noShowCount,
                'completion_rate' => $completionRate,
                'loss_rate' => $lossRate,
                'queue_avg_wait_minutes' => $queueAvgWait,
                'queue_avg_service_minutes' => $queueAvgService,
            ],
            'appointments' => AppointmentResource::collection($appointments->items())->resolve(),
            'pagination' => [
                'current_page' => $appointments->currentPage(),
                'last_page' => $appointments->lastPage(),
                'per_page' => $appointments->perPage(),
                'total' => $appointments->total(),
            ],
            'options' => [
                'branches' => BranchResource::collection($branches)->resolve(),
                'services' => $services->map(fn (Service $service): array => [
                    'id' => $service->id,
                    'name' => $service->name,
                    'duration_minutes' => $service->duration_minutes,
                    'price' => (float) $service->price,
                ])->values()->all(),
                'providers' => $providers->map(fn (ServiceProvider $provider): array => [
                    'id' => $provider->id,
                    'name' => $provider->name,
                    'specialization' => $provider->specialization,
                    'room_number' => $provider->room_number,
                ])->values()->all(),
                'statuses' => [
                    Appointment::STATUS_CONFIRMED,
                    Appointment::STATUS_CHECKED_IN,
                    Appointment::STATUS_WAITING,
                    Appointment::STATUS_SERVING,
                    Appointment::STATUS_COMPLETED,
                    Appointment::STATUS_CANCELLED,
                    Appointment::STATUS_NO_SHOW,
                ],
            ],
        ]);
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        [$query, $filters] = $this->buildReportQuery($request);

        $filename = "slotwise_report_{$filters['start_date']}_to_{$filters['end_date']}.csv";

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ];

        return response()->stream(function () use ($query): void {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, [
                'Reference Code',
                'Appointment Date',
                'Start Time',
                'End Time',
                'Branch',
                'Service',
                'Doctor / Specialist',
                'Patient Name',
                'Patient Phone',
                'Patient Email',
                'Status',
                'Booking Source',
            ]);

            $query->orderByDesc('appointment_date')
                ->orderByDesc('start_time')
                ->chunk(200, function ($appointments) use ($handle): void {
                    foreach ($appointments as $apt) {
                        fputcsv($handle, [
                            $apt->reference_code,
                            $apt->appointment_date?->toDateString(),
                            $apt->start_time,
                            $apt->end_time,
                            $apt->branch->name ?? 'N/A',
                            $apt->service->name ?? 'N/A',
                            $apt->provider?->name ?? 'N/A',
                            $apt->customer_name,
                            $apt->customer_phone,
                            $apt->customer_email,
                            $apt->status,
                            $apt->booking_source,
                        ]);
                    }
                });

            fclose($handle);
        }, 200, $headers);
    }

    /**
     * @return array{0: Builder<Appointment>, 1: array<string, mixed>, 2: bool}
     */
    protected function buildReportQuery(Request $request): array
    {
        $user = $request->user();
        $canSwitchBranch = $user->hasAnyRole(['Super Admin', 'Admin']) || ! $user->branch_id;

        $requestedBranchId = $request->integer('branch_id');
        $branchId = $canSwitchBranch
            ? ($requestedBranchId > 0 ? $requestedBranchId : null)
            : $user->branch_id;

        $timezone = ($branchId
            ? Branch::query()->where('id', $branchId)->value('timezone')
            : Branch::query()->where('is_active', true)->value('timezone')) ?? config('app.timezone');

        $startDate = (string) $request->input('start_date', Carbon::now($timezone)->startOfMonth()->toDateString());
        $endDate = (string) $request->input('end_date', Carbon::now($timezone)->toDateString());

        $serviceId = $request->integer('service_id') > 0 ? $request->integer('service_id') : null;
        $providerId = $request->integer('provider_id') > 0 ? $request->integer('provider_id') : null;
        $status = trim((string) $request->input('status', ''));
        $statusFilter = $status !== '' ? $status : null;

        $query = Appointment::query()
            ->with(['branch', 'service', 'provider.user', 'queueToken'])
            ->whereDate('appointment_date', '>=', $startDate)
            ->whereDate('appointment_date', '<=', $endDate);

        if ($branchId) {
            $query->where('branch_id', $branchId);
        }
        if ($serviceId) {
            $query->where('service_id', $serviceId);
        }
        if ($providerId) {
            $query->where('provider_id', $providerId);
        }
        if ($statusFilter) {
            $query->where('status', $statusFilter);
        }

        return [
            $query,
            [
                'start_date' => $startDate,
                'end_date' => $endDate,
                'branch_id' => $branchId,
                'service_id' => $serviceId,
                'provider_id' => $providerId,
                'status' => $statusFilter,
            ],
            $canSwitchBranch,
        ];
    }
}
