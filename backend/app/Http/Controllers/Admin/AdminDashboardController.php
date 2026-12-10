<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\Branch;
use App\Models\QueueToken;
use App\Models\Service;
use App\Models\ServiceProvider;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AdminDashboardController extends Controller
{
    public function index(Request $request): View
    {
        $user = Auth::user();
        $selectedBranchId = $user->branch_id ?: $request->input('branch_id');
        $today = Carbon::today()->toDateString();

        // Base query with optional branch filter
        $aptQuery = Appointment::query();
        $queueQuery = QueueToken::query()->where('token_date', $today);

        if ($selectedBranchId) {
            $aptQuery->where('branch_id', $selectedBranchId);
            $queueQuery->where('branch_id', $selectedBranchId);
        }

        // Metrics
        $totalAppointments = (clone $aptQuery)->count();
        $todayAppointments = (clone $aptQuery)->whereDate('appointment_date', $today)->count();
        $confirmedAppointments = (clone $aptQuery)->where('status', Appointment::STATUS_CONFIRMED)->count();
        $completedAppointments = (clone $aptQuery)->where('status', Appointment::STATUS_COMPLETED)->count();
        $cancelledAppointments = (clone $aptQuery)->where('status', Appointment::STATUS_CANCELLED)->count();
        $totalCustomers = User::role('Customer')->count();

        $currentlyWaiting = (clone $queueQuery)->where('status', QueueToken::STATUS_WAITING)->count();
        $currentlyServing = (clone $queueQuery)->where('status', QueueToken::STATUS_SERVING)->count();

        // Branch-wise Breakdown
        $branchStats = Branch::withCount([
            'appointments as total_appointments',
            'appointments as today_appointments' => fn ($q) => $q->whereDate('appointment_date', $today),
            'queueTokens as waiting_tokens' => fn ($q) => $q->where('token_date', $today)->where('status', QueueToken::STATUS_WAITING),
        ])->get();

        // Service-wise Breakdown
        $serviceStats = Service::withCount('appointments')->orderBy('appointments_count', 'desc')->take(5)->get();

        // Provider-wise Breakdown
        $providerStats = ServiceProvider::with(['user'])->withCount([
            'appointments as total_appointments',
            'appointments as completed_appointments' => fn ($q) => $q->where('status', Appointment::STATUS_COMPLETED),
        ])->get();

        // Recent Appointments
        $recentAppointments = (clone $aptQuery)->with(['branch', 'service', 'provider.user'])
            ->orderBy('created_at', 'desc')
            ->take(8)
            ->get();

        $branches = Branch::where('is_active', true)->get();

        return view('admin.dashboard', compact(
            'totalAppointments',
            'todayAppointments',
            'confirmedAppointments',
            'completedAppointments',
            'cancelledAppointments',
            'totalCustomers',
            'currentlyWaiting',
            'currentlyServing',
            'branchStats',
            'serviceStats',
            'providerStats',
            'recentAppointments',
            'branches',
            'selectedBranchId'
        ));
    }
}
