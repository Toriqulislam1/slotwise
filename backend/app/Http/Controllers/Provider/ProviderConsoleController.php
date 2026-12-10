<?php

namespace App\Http\Controllers\Provider;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\QueueToken;
use App\Services\QueueManagementService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class ProviderConsoleController extends Controller
{
    public function __construct(
        protected QueueManagementService $queueService
    ) {}

    /**
     * Provider Roster and Room Queue Console.
     */
    public function index(): View
    {
        $user = Auth::user();
        $provider = $user->serviceProvider;

        if (! $provider) {
            abort(403, 'User is not configured as a service provider.');
        }

        $branch = $provider->branches->first() ?? $user->branch;
        $branchId = $branch ? $branch->id : 1;
        $today = Carbon::now($branch ? $branch->timezone : 'UTC')->toDateString();

        // My appointments today
        $todayAppointments = Appointment::with(['service', 'queueToken'])
            ->where('provider_id', $provider->id)
            ->whereDate('appointment_date', $today)
            ->orderBy('start_time', 'asc')
            ->get();

        // My currently serving patient in my room
        $currentlyServing = QueueToken::with(['service', 'appointment'])
            ->where('branch_id', $branchId)
            ->where('token_date', $today)
            ->where('counter_number', $provider->room_number ?: "Room #{$provider->id}")
            ->where('status', QueueToken::STATUS_SERVING)
            ->first();

        // Waiting queue for services this provider delivers
        $serviceIds = $provider->services->pluck('id')->toArray();
        $waitingTokens = QueueToken::with('service')
            ->where('branch_id', $branchId)
            ->where('token_date', $today)
            ->where('status', QueueToken::STATUS_WAITING)
            ->whereIn('service_id', $serviceIds)
            ->where(function ($q) use ($provider) {
                $q->where('provider_id', $provider->id)
                    ->orWhereNull('provider_id');
            })
            ->orderBy('priority', 'asc')
            ->orderBy('daily_sequence', 'asc')
            ->get();

        return view('provider.queue', compact('provider', 'branch', 'todayAppointments', 'currentlyServing', 'waitingTokens'));
    }

    /**
     * Call next waiting patient directly to provider's consultation room.
     */
    public function callNext(Request $request): RedirectResponse
    {
        $user = Auth::user();
        $provider = $user->serviceProvider;
        $branch = $provider->branches->first() ?? $user->branch;
        $room = $provider->room_number ?: "Room #{$provider->id}";

        $called = $this->queueService->callNext(
            $branch->id,
            $room,
            null,
            $provider->id,
            $user
        );

        if (! $called) {
            return back()->with('error', 'No waiting patients found for your services right now.');
        }

        return back()->with('success', "Patient {$called->customer_name} (Token {$called->token_number}) called into {$room}.");
    }

    /**
     * Complete patient consultation.
     */
    public function complete(QueueToken $token): RedirectResponse
    {
        $this->queueService->completeToken($token, Auth::user());

        return back()->with('success', "Consultation for Token [{$token->token_number}] marked as completed.");
    }
}
