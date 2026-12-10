@extends('layouts.app', ['title' => 'Executive Reports & Analytics'])

@section('content')
    <div class="row mb-4 align-items-center">
        <div class="col-md-7">
            <h3 class="fw-bold text-dark mb-1">
                <i class="fa-solid fa-file-invoice text-primary me-2"></i>Executive Reports & Audit Logs
            </h3>
            <p class="text-muted mb-0">Detailed historical tracking, service times, and queue latency analytics</p>
        </div>
        <div class="col-md-5 text-md-end mt-3 mt-md-0">
            <a href="{{ route('admin.reports.export', request()->all()) }}" class="btn btn-success fw-bold shadow-sm">
                <i class="fa-solid fa-file-excel me-2"></i>Export CSV / Excel
            </a>
        </div>
    </div>

    <!-- Filter Control Panel -->
    <div class="card card-custom shadow-sm mb-4">
        <div class="card-body p-4">
            <form action="{{ route('admin.reports.index') }}" method="GET">
                <div class="row g-3">
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Start Date</label>
                        <input type="date" name="start_date" class="form-control" value="{{ $startDate }}">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">End Date</label>
                        <input type="date" name="end_date" class="form-control" value="{{ $endDate }}">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small fw-semibold">Branch</label>
                        <select name="branch_id" class="form-select">
                            <option value="">All Branches</option>
                            @foreach ($branches as $b)
                                <option value="{{ $b->id }}" {{ $branchId == $b->id ? 'selected' : '' }}>
                                    {{ $b->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small fw-semibold">Service</label>
                        <select name="service_id" class="form-select">
                            <option value="">All Services</option>
                            @foreach ($services as $s)
                                <option value="{{ $s->id }}" {{ $serviceId == $s->id ? 'selected' : '' }}>
                                    {{ $s->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small fw-semibold">Status</label>
                        <select name="status" class="form-select">
                            <option value="">All Statuses</option>
                            <option value="confirmed" {{ $status === 'confirmed' ? 'selected' : '' }}>Confirmed</option>
                            <option value="checked_in" {{ $status === 'checked_in' ? 'selected' : '' }}>Checked In</option>
                            <option value="serving" {{ $status === 'serving' ? 'selected' : '' }}>Serving</option>
                            <option value="completed" {{ $status === 'completed' ? 'selected' : '' }}>Completed</option>
                            <option value="cancelled" {{ $status === 'cancelled' ? 'selected' : '' }}>Cancelled</option>
                            <option value="no_show" {{ $status === 'no_show' ? 'selected' : '' }}>No Show</option>
                        </select>
                    </div>
                    <div class="col-12 text-end mt-3">
                        <a href="{{ route('admin.reports.index') }}" class="btn btn-outline-secondary me-2">Reset
                            Filters</a>
                        <button type="submit" class="btn btn-primary px-4 fw-semibold">
                            <i class="fa-solid fa-filter me-1"></i>Apply Filter
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- Statistical Performance Metrics in Selected Range -->
    <div class="row g-3 mb-4">
        <div class="col-sm-6 col-lg-3">
            <div class="card card-custom p-3 bg-white text-center">
                <span class="text-muted small fw-bold">TOTAL APPOINTMENTS</span>
                <h2 class="fw-bold text-dark mt-1 mb-0">{{ $totalCount }}</h2>
            </div>
        </div>
        <div class="col-sm-6 col-lg-3">
            <div class="card card-custom p-3 bg-white text-center">
                <span class="text-muted small fw-bold">COMPLETED VISITS</span>
                <h2 class="fw-bold text-success mt-1 mb-0">{{ $completedCount }}</h2>
                <div class="small text-muted">{{ $totalCount > 0 ? round(($completedCount / $totalCount) * 100, 1) : 0 }}%
                    Completion Rate</div>
            </div>
        </div>
        <div class="col-sm-6 col-lg-3">
            <div class="card card-custom p-3 bg-white text-center">
                <span class="text-muted small fw-bold">AVG. WAITING TIME</span>
                <h2 class="fw-bold text-primary mt-1 mb-0">{{ $queueAvgWait }} <small class="fs-6 text-muted">min</small>
                </h2>
                <div class="small text-muted">Lobby to Consultation Room</div>
            </div>
        </div>
        <div class="col-sm-6 col-lg-3">
            <div class="card card-custom p-3 bg-white text-center">
                <span class="text-muted small fw-bold">CANCELLATION & NO-SHOW</span>
                <h2 class="fw-bold text-danger mt-1 mb-0">{{ $cancelledCount + $noShowCount }}</h2>
                <div class="small text-muted">Loss Rate:
                    {{ $totalCount > 0 ? round((($cancelledCount + $noShowCount) / $totalCount) * 100, 1) : 0 }}%</div>
            </div>
        </div>
    </div>

    <!-- Tabular Report Results -->
    <div class="card card-custom shadow-sm">
        <div class="card-header bg-white py-3 border-bottom d-flex justify-content-between align-items-center">
            <h5 class="fw-bold text-dark mb-0">Filtered Appointment Records</h5>
            <span class="badge bg-secondary">{{ $appointments->total() }} Records Found</span>
        </div>
        <div class="card-body p-0">
            @if ($appointments->isEmpty())
                <div class="text-center py-5 text-muted">
                    <i class="fa-solid fa-folder-open fa-2x mb-2 text-secondary"></i>
                    <div>No appointments found for the selected date range and filter criteria.</div>
                </div>
            @else
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th class="ps-4">Reference</th>
                                <th>Date & Time</th>
                                <th>Facility</th>
                                <th>Service</th>
                                <th>Specialist</th>
                                <th>Patient Info</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($appointments as $apt)
                                <tr>
                                    <td class="ps-4"><code>{{ $apt->reference_code }}</code></td>
                                    <td>
                                        <div class="fw-semibold">{{ $apt->appointment_date->format('M d, Y') }}</div>
                                        <span class="badge bg-light text-secondary border">
                                            {{ \Carbon\Carbon::parse($apt->start_time)->format('h:i A') }} -
                                            {{ \Carbon\Carbon::parse($apt->end_time)->format('h:i A') }}
                                        </span>
                                    </td>
                                    <td>{{ $apt->branch->name }}</td>
                                    <td>{{ $apt->service->name }}</td>
                                    <td>{{ $apt->provider?->name ?? 'Any Specialist' }}</td>
                                    <td>
                                        <div class="fw-bold text-dark">{{ $apt->customer_name }}</div>
                                        <div class="small text-muted">{{ $apt->customer_phone }}</div>
                                    </td>
                                    <td>
                                        @php
                                            $badgeClass = match ($apt->status) {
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
                                            class="badge {{ $badgeClass }}">{{ strtoupper(str_replace('_', ' ', $apt->status)) }}</span>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="p-3 border-top">
                    {{ $appointments->links() }}
                </div>
            @endif
        </div>
    </div>
@endsection
