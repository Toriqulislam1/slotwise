<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\Branch;
use App\Models\QueueToken;
use App\Models\Service;
use App\Models\ServiceProvider;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    /**
     * Comprehensive Executive Reporting Center.
     */
    public function index(Request $request): View
    {
        $startDate = $request->input('start_date', Carbon::now()->startOfMonth()->toDateString());
        $endDate = $request->input('end_date', Carbon::now()->toDateString());
        $branchId = $request->input('branch_id');
        $serviceId = $request->input('service_id');
        $providerId = $request->input('provider_id');
        $status = $request->input('status');

        $query = Appointment::with(['branch', 'service', 'provider.user', 'queueToken'])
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
        if ($status) {
            $query->where('status', $status);
        }

        $appointments = (clone $query)->orderBy('appointment_date', 'desc')->paginate(20)->withQueryString();

        // Statistical KPIs for range
        $totalCount = (clone $query)->count();
        $completedCount = (clone $query)->where('status', Appointment::STATUS_COMPLETED)->count();
        $cancelledCount = (clone $query)->where('status', Appointment::STATUS_CANCELLED)->count();
        $noShowCount = (clone $query)->where('status', Appointment::STATUS_NO_SHOW)->count();

        // Average wait time from queue tokens in range
        $queueAvgWait = (int) QueueToken::whereDate('token_date', '>=', $startDate)
            ->whereDate('token_date', '<=', $endDate)
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->whereNotNull('wait_time_minutes')
            ->avg('wait_time_minutes');

        $queueAvgService = (int) QueueToken::whereDate('token_date', '>=', $startDate)
            ->whereDate('token_date', '<=', $endDate)
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId))
            ->whereNotNull('service_time_minutes')
            ->avg('service_time_minutes');

        $branches = Branch::where('is_active', true)->get();
        $services = Service::where('is_active', true)->get();
        $providers = ServiceProvider::where('is_active', true)->with('user')->get();

        return view('admin.reports.index', compact(
            'appointments',
            'startDate',
            'endDate',
            'branchId',
            'serviceId',
            'providerId',
            'status',
            'totalCount',
            'completedCount',
            'cancelledCount',
            'noShowCount',
            'queueAvgWait',
            'queueAvgService',
            'branches',
            'services',
            'providers'
        ));
    }

    /**
     * Export filtered dataset to CSV / Excel compatible format.
     */
    public function exportCsv(Request $request): StreamedResponse
    {
        $startDate = $request->input('start_date', Carbon::now()->startOfMonth()->toDateString());
        $endDate = $request->input('end_date', Carbon::now()->toDateString());
        $branchId = $request->input('branch_id');
        $serviceId = $request->input('service_id');
        $providerId = $request->input('provider_id');
        $status = $request->input('status');

        $query = Appointment::with(['branch', 'service', 'provider.user'])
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
        if ($status) {
            $query->where('status', $status);
        }

        $filename = "slotwise_report_{$startDate}_to_{$endDate}.csv";

        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ];

        return response()->stream(function () use ($query) {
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

            $query->chunk(200, function ($appointments) use ($handle) {
                foreach ($appointments as $apt) {
                    fputcsv($handle, [
                        $apt->reference_code,
                        $apt->appointment_date->toDateString(),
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
}
