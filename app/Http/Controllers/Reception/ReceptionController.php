<?php

namespace App\Http\Controllers\Reception;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\Branch;
use App\Models\QueueToken;
use App\Models\Service;
use App\Models\ServiceProvider;
use App\Services\AppointmentBookingService;
use App\Services\QueueManagementService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class ReceptionController extends Controller
{
    public function __construct(
        protected QueueManagementService $queueService,
        protected AppointmentBookingService $bookingService
    ) {}

    /**
     * Receptionist Speed-Desk POS Console.
     */
    public function desk(Request $request): View
    {
        $user = Auth::user();
        $branchId = $user->branch_id ?: ($request->input('branch_id') ?: Branch::first()->id);
        $branch = Branch::findOrFail($branchId);
        $today = Carbon::now($branch->timezone)->toDateString();

        $search = $request->input('search');
        $appointmentsQuery = Appointment::with(['service', 'provider.user', 'queueToken'])
            ->where('branch_id', $branchId)
            ->whereDate('appointment_date', $today);

        if ($search) {
            $appointmentsQuery->where(function ($q) use ($search) {
                $q->where('reference_code', 'like', "%{$search}%")
                  ->orWhere('customer_name', 'like', "%{$search}%")
                  ->orWhere('customer_phone', 'like', "%{$search}%");
            });
        }

        $todayAppointments = $appointmentsQuery->orderBy('start_time', 'asc')->get();

        // Queue Snapshot
        $queueSnapshot = $this->queueService->getLiveQueueSnapshot($branchId);

        // Metadata for walk-in and counters
        $branches = Branch::where('is_active', true)->get();
        $services = Service::where('is_active', true)->get();
        $providers = ServiceProvider::where('is_active', true)->with('user')->get();

        return view('reception.desk', compact(
            'branch',
            'branches',
            'today',
            'search',
            'todayAppointments',
            'queueSnapshot',
            'services',
            'providers'
        ));
    }

    /**
     * Issue a walk-in token directly at the reception desk.
     */
    public function storeWalkIn(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'service_id' => ['required', 'integer', 'exists:services,id'],
            'customer_name' => ['required', 'string', 'max:150'],
            'customer_phone' => ['nullable', 'string', 'max:30'],
            'provider_id' => ['nullable', 'integer', 'exists:service_providers,id'],
        ]);

        $token = $this->queueService->generateTokenForWalkIn(
            (int) $validated['branch_id'],
            (int) $validated['service_id'],
            $validated['customer_name'],
            $validated['customer_phone'] ?? null,
            ! empty($validated['provider_id']) ? (int) $validated['provider_id'] : null,
            Auth::user()
        );

        return back()->with('success', "Walk-in token [{$token->token_number}] issued for {$token->customer_name}.");
    }

    /**
     * Instant Check-in an appointment and generate high-priority queue token.
     */
    public function checkIn(Appointment $appointment): RedirectResponse
    {
        try {
            $token = $this->queueService->generateTokenForAppointment($appointment, Auth::user());

            return back()->with('success', "Customer checked in! Queue token [{$token->token_number}] issued (Priority 1).");
        } catch (\Throwable $e) {
            return back()->with('error', 'Check-in failed: ' . $e->getMessage());
        }
    }

    /**
     * Counter: Call Next customer in queue.
     */
    public function callNext(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'counter_number' => ['required', 'string', 'max:50'],
            'service_id' => ['nullable', 'integer', 'exists:services,id'],
        ]);

        $calledToken = $this->queueService->callNext(
            (int) $validated['branch_id'],
            $validated['counter_number'],
            ! empty($validated['service_id']) ? (int) $validated['service_id'] : null,
            null,
            Auth::user()
        );

        if (! $calledToken) {
            return back()->with('error', 'No customers currently waiting in this queue.');
        }

        return back()->with('success', "Called Token [{$calledToken->token_number}] ({$calledToken->customer_name}) to {$validated['counter_number']}.");
    }

    /**
     * Counter: Skip token.
     */
    public function skip(QueueToken $token, Request $request): RedirectResponse
    {
        $this->queueService->skipToken($token, $request->input('reason', 'Absent at counter call'), Auth::user());

        return back()->with('success', "Token [{$token->token_number}] marked as skipped.");
    }

    /**
     * Counter: Recall token.
     */
    public function recall(QueueToken $token): RedirectResponse
    {
        $this->queueService->recallToken($token, Auth::user());

        return back()->with('success', "Token [{$token->token_number}] recalled (Attempt #{$token->recall_count}).");
    }

    /**
     * Counter: Mark token serving as completed.
     */
    public function complete(QueueToken $token): RedirectResponse
    {
        $this->queueService->completeToken($token, Auth::user());

        return back()->with('success', "Token [{$token->token_number}] marked as completed.");
    }

    /**
     * Counter: Transfer token to another service.
     */
    public function transfer(QueueToken $token, Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'new_service_id' => ['required', 'integer', 'exists:services,id'],
        ]);

        $transferred = $this->queueService->transferToken($token, (int) $validated['new_service_id'], Auth::user());

        return back()->with('success', "Token [{$transferred->token_number}] transferred to {$transferred->service->name}.");
    }
}
