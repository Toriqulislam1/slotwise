@extends('layouts.app', ['title' => 'Executive Analytics Dashboard'])

@section('content')
    <div class="row mb-4 align-items-center">
        <div class="col-md-7">
            <h3 class="fw-bold text-dark mb-1">
                <i class="fa-solid fa-chart-pie text-primary me-2"></i>Executive Analytics Dashboard
            </h3>
            <p class="text-muted mb-0">Real-time facility utilization, appointment volumes, and queue performance</p>
        </div>
        <div class="col-md-5 text-md-end mt-3 mt-md-0">
            <!-- Branch Switcher -->
            <form action="{{ route('admin.dashboard') }}" method="GET" class="d-inline-flex gap-2 align-items-center">
                <label class="text-muted small fw-semibold">Facility:</label>
                <select name="branch_id" class="form-select form-select-sm" onchange="this.form.submit()">
                    <option value="">All Branches (Global)</option>
                    @foreach ($branches as $b)
                        <option value="{{ $b->id }}" {{ $selectedBranchId == $b->id ? 'selected' : '' }}>
                            {{ $b->name }}</option>
                    @endforeach
                </select>
            </form>
        </div>
    </div>

    <!-- Primary Metric KPI Cards -->
    <div class="row g-3 mb-4">
        <!-- Today's Appointments -->
        <div class="col-sm-6 col-xl-3">
            <div class="card card-custom p-3 border-start border-primary border-4">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <span class="text-muted small fw-bold text-uppercase">Today's Appointments</span>
                        <h2 class="fw-bold text-dark mt-1 mb-0">{{ $todayAppointments }}</h2>
                    </div>
                    <div class="p-3 bg-light rounded-circle text-primary">
                        <i class="fa-regular fa-calendar fa-2x"></i>
                    </div>
                </div>
                <div class="small text-muted mt-2">
                    <i class="fa-solid fa-chart-simple text-primary me-1"></i>Total All-Time:
                    <strong>{{ $totalAppointments }}</strong>
                </div>
            </div>
        </div>

        <!-- Confirmed / Scheduled -->
        <div class="col-sm-6 col-xl-3">
            <div class="card card-custom p-3 border-start border-info border-4">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <span class="text-muted small fw-bold text-uppercase">Confirmed & Upcoming</span>
                        <h2 class="fw-bold text-dark mt-1 mb-0">{{ $confirmedAppointments }}</h2>
                    </div>
                    <div class="p-3 bg-light rounded-circle text-info">
                        <i class="fa-solid fa-calendar-check fa-2x"></i>
                    </div>
                </div>
                <div class="small text-muted mt-2">
                    <i class="fa-solid fa-circle-check text-info me-1"></i>Awaiting arrival
                </div>
            </div>
        </div>

        <!-- Currently Waiting in Queue -->
        <div class="col-sm-6 col-xl-3">
            <div class="card card-custom p-3 border-start border-warning border-4">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <span class="text-muted small fw-bold text-uppercase">Lobby Queue Waiting</span>
                        <h2 class="fw-bold text-warning mt-1 mb-0">{{ $currentlyWaiting }}</h2>
                    </div>
                    <div class="p-3 bg-light rounded-circle text-warning">
                        <i class="fa-solid fa-users fa-2x"></i>
                    </div>
                </div>
                <div class="small text-muted mt-2">
                    <i class="fa-solid fa-door-open text-warning me-1"></i>Currently in Rooms:
                    <strong>{{ $currentlyServing }}</strong>
                </div>
            </div>
        </div>

        <!-- Completed Consultations -->
        <div class="col-sm-6 col-xl-3">
            <div class="card card-custom p-3 border-start border-success border-4">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <span class="text-muted small fw-bold text-uppercase">Completed Visits</span>
                        <h2 class="fw-bold text-success mt-1 mb-0">{{ $completedAppointments }}</h2>
                    </div>
                    <div class="p-3 bg-light rounded-circle text-success">
                        <i class="fa-solid fa-clipboard-check fa-2x"></i>
                    </div>
                </div>
                <div class="small text-muted mt-2">
                    <i class="fa-solid fa-ban text-danger me-1"></i>Cancelled:
                    <strong>{{ $cancelledAppointments }}</strong>
                </div>
            </div>
        </div>
    </div>

    <!-- Breakdown Rows -->
    <div class="row g-4 mb-4">
        <!-- Branch Performance Table -->
        <div class="col-lg-7">
            <div class="card card-custom h-100 shadow-sm">
                <div class="card-header bg-white py-3 border-bottom d-flex justify-content-between align-items-center">
                    <h5 class="fw-bold text-dark mb-0">
                        <i class="fa-solid fa-building me-2 text-primary"></i>Branch Facility Operations
                    </h5>
                    <span class="badge bg-light text-dark border">{{ $branchStats->count() }} Active Centers</span>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th class="ps-4">Facility Name</th>
                                    <th>Code</th>
                                    <th>Today's Bookings</th>
                                    <th>Live Waiting</th>
                                    <th>Total All-Time</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($branchStats as $bs)
                                    <tr>
                                        <td class="ps-4 fw-bold text-dark">
                                            {{ $bs->name }}
                                            <div class="small text-muted">{{ $bs->city }} ({{ $bs->timezone }})</div>
                                        </td>
                                        <td><span class="badge bg-light text-primary border">{{ $bs->code }}</span>
                                        </td>
                                        <td><strong class="text-primary">{{ $bs->today_appointments }}</strong></td>
                                        <td>
                                            <span
                                                class="badge {{ $bs->waiting_tokens > 0 ? 'bg-warning text-dark' : 'bg-light text-muted border' }}">
                                                {{ $bs->waiting_tokens }} waiting
                                            </span>
                                        </td>
                                        <td class="fw-semibold text-muted">{{ $bs->total_appointments }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- Top Services & Specialists -->
        <div class="col-lg-5">
            <div class="card card-custom h-100 shadow-sm">
                <div class="card-header bg-white py-3 border-bottom">
                    <h5 class="fw-bold text-dark mb-0">
                        <i class="fa-solid fa-user-doctor text-primary me-2"></i>Specialist Utilization
                    </h5>
                </div>
                <div class="card-body p-0">
                    <ul class="list-group list-group-flush">
                        @foreach ($providerStats as $ps)
                            <li class="list-group-item d-flex justify-content-between align-items-center p-3">
                                <div>
                                    <div class="fw-bold text-dark">{{ $ps->name }}</div>
                                    <div class="small text-muted">{{ $ps->specialization }} &bull;
                                        {{ $ps->room_number ?? 'Suite' }}</div>
                                </div>
                                <div class="text-end">
                                    <span class="badge bg-primary fs-6">{{ $ps->total_appointments }} Bookings</span>
                                    <div class="small text-success mt-1"><i
                                            class="fa-solid fa-check me-1"></i>{{ $ps->completed_appointments }} Completed
                                    </div>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </div>
        </div>
    </div>

    <!-- Recent Appointments Log -->
    <div class="card card-custom shadow-sm">
        <div class="card-header bg-white py-3 border-bottom d-flex justify-content-between align-items-center">
            <h5 class="fw-bold text-dark mb-0">
                <i class="fa-solid fa-clock-rotate-left text-primary me-2"></i>Recent Booking Activity Log
            </h5>
            <a href="{{ route('admin.reports.index') }}" class="btn btn-sm btn-outline-primary">View Full Report</a>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th class="ps-4">Reference</th>
                            <th>Date & Time</th>
                            <th>Facility</th>
                            <th>Service</th>
                            <th>Specialist</th>
                            <th>Patient</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($recentAppointments as $ra)
                            <tr>
                                <td class="ps-4 fw-bold"><code>{{ $ra->reference_code }}</code></td>
                                <td>{{ $ra->appointment_date->format('M d, Y') }}
                                    ({{ \Carbon\Carbon::parse($ra->start_time)->format('h:i A') }})</td>
                                <td>{{ $ra->branch->name }}</td>
                                <td>{{ $ra->service->name }}</td>
                                <td>{{ $ra->provider?->name ?? 'Any Specialist' }}</td>
                                <td>
                                    <div>{{ $ra->customer_name }}</div>
                                    <div class="small text-muted">{{ $ra->customer_phone }}</div>
                                </td>
                                <td>
                                    @php
                                        $badgeClass = match ($ra->status) {
                                            'confirmed' => 'bg-primary',
                                            'checked_in' => 'bg-info text-dark',
                                            'waiting' => 'bg-warning text-dark',
                                            'serving' => 'bg-success',
                                            'completed' => 'bg-secondary',
                                            'cancelled' => 'bg-danger',
                                            default => 'bg-light text-dark',
                                        };
                                    @endphp
                                    <span
                                        class="badge {{ $badgeClass }}">{{ strtoupper(str_replace('_', ' ', $ra->status)) }}</span>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection
