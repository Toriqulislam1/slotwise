@extends('layouts.app', ['title' => 'Provider Consultation Console'])

@section('content')
    <div class="row mb-4 align-items-center">
        <div class="col-md-7">
            <div class="d-flex align-items-center flex-wrap gap-2 mb-1">
                <h3 class="fw-bold text-dark mb-0">
                    <i class="fa-solid fa-stethoscope text-primary me-2"></i>{{ $provider->name }}
                </h3>
                @if (!empty($canSwitchProvider) && isset($allProviders) && $allProviders->count() > 1)
                    <form method="GET" action="{{ route('provider.queue') }}" class="d-inline-flex align-items-center ms-md-2">
                        <select name="provider_id" onchange="this.form.submit()" class="form-select form-select-sm border-primary shadow-sm" style="max-width: 260px;">
                            @foreach ($allProviders as $p)
                                <option value="{{ $p->id }}" {{ $provider->id === $p->id ? 'selected' : '' }}>
                                    {{ $p->name }} ({{ $p->room_number ?? 'Room #' . $p->id }})
                                </option>
                            @endforeach
                        </select>
                    </form>
                @endif
            </div>
            <p class="text-muted mb-0">
                <span class="badge bg-light text-primary border me-2">{{ $provider->specialization }}</span>
                <i
                    class="fa-solid fa-door-closed text-secondary me-1"></i>{{ $provider->room_number ?? 'Consultation Suite' }}
            </p>
        </div>
        <div class="col-md-5 text-md-end mt-3 mt-md-0">
            <form action="{{ route('provider.callNext') }}" method="POST" class="d-inline">
                @csrf
                @if (!empty($canSwitchProvider))
                    <input type="hidden" name="provider_id" value="{{ $provider->id }}">
                @endif
                <button type="submit" class="btn btn-primary btn-lg fw-bold px-4 shadow-sm">
                    <i class="fa-solid fa-bullhorn me-2"></i>Call Next Patient
                </button>
            </form>
        </div>
    </div>

    <div class="row g-4">
        <!-- Left: Today's Consultation Room & Current Patient -->
        <div class="col-xl-5">
            <div class="card card-custom shadow-sm mb-4 border-primary">
                <div class="card-header bg-primary text-white py-3">
                    <h5 class="fw-bold mb-0"><i class="fa-solid fa-hospital-user me-2"></i>Currently in Room</h5>
                </div>
                <div class="card-body p-4 text-center">
                    @if ($currentlyServing)
                        <span class="badge bg-success px-3 py-1 fs-6 text-uppercase mb-2">In Consultation</span>
                        <h1 class="display-3 fw-bold text-primary my-2">{{ $currentlyServing->token_number }}</h1>
                        <h3 class="fw-bold text-dark mb-1">{{ $currentlyServing->customer_name }}</h3>
                        <div class="text-muted mb-3">{{ $currentlyServing->service->name }}</div>

                        <div class="p-3 bg-light rounded-3 border mb-4 text-start">
                            <div class="small text-muted mb-1"><i class="fa-regular fa-clock me-1"></i>Consultation Started:
                                {{ $currentlyServing->serving_start_at?->format('h:i A') }}</div>
                            @if ($currentlyServing->appointment)
                                <div class="small text-muted mb-1"><i class="fa-solid fa-hashtag me-1"></i>Ref Code:
                                    <code>{{ $currentlyServing->appointment->reference_code }}</code></div>
                                @if ($currentlyServing->appointment->notes)
                                    <div class="small text-dark mt-2 p-2 bg-white rounded border">
                                        <strong>Complaint:</strong> {{ $currentlyServing->appointment->notes }}</div>
                                @endif
                            @endif
                        </div>

                        <form action="{{ route('provider.complete', $currentlyServing->id) }}" method="POST">
                            @csrf
                            <button type="submit" class="btn btn-success btn-lg w-100 fw-bold">
                                <i class="fa-solid fa-circle-check me-2"></i>Finish Consultation & Mark Completed
                            </button>
                        </form>
                    @else
                        <div class="py-5 text-muted">
                            <i class="fa-solid fa-bed-pulse fa-3x mb-3 text-secondary"></i>
                            <h5>No patient currently inside the room</h5>
                            <p class="small text-muted mb-0">Click "Call Next Patient" to summon the next patient in queue.
                            </p>
                        </div>
                    @endif
                </div>
            </div>

            <!-- Waiting Queue for My Services -->
            <div class="card card-custom shadow-sm">
                <div class="card-header bg-white py-3 border-bottom d-flex justify-content-between align-items-center">
                    <h6 class="fw-bold text-dark mb-0"><i class="fa-solid fa-users text-warning me-2"></i>Waiting in Lobby
                        for You</h6>
                    <span class="badge bg-warning text-dark">{{ $waitingTokens->count() }} Waiting</span>
                </div>
                <div class="card-body p-0">
                    @if ($waitingTokens->isEmpty())
                        <div class="text-center py-4 text-muted small">No patients currently waiting.</div>
                    @else
                        <ul class="list-group list-group-flush">
                            @foreach ($waitingTokens as $wait)
                                <li class="list-group-item d-flex justify-content-between align-items-center py-3">
                                    <div>
                                        <span class="badge bg-dark fs-6 me-2">{{ $wait->token_number }}</span>
                                        <strong class="text-dark">{{ $wait->customer_name }}</strong>
                                        <div class="small text-muted">{{ $wait->service->name }}</div>
                                    </div>
                                    <div>
                                        <span class="badge {{ $wait->priority === 1 ? 'bg-primary' : 'bg-secondary' }}">
                                            {{ $wait->priority === 1 ? 'Booked' : 'Walk-in' }}
                                        </span>
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            </div>
        </div>

        <!-- Right: Today's Roster / Scheduled Appointments -->
        <div class="col-xl-7">
            <div class="card card-custom shadow-sm h-100">
                <div class="card-header bg-white py-3 border-bottom d-flex justify-content-between align-items-center">
                    <h5 class="fw-bold text-dark mb-0"><i class="fa-regular fa-calendar-days text-primary me-2"></i>Today's
                        Scheduled Appointments</h5>
                    <span class="badge bg-primary">{{ $todayAppointments->count() }} Total Today</span>
                </div>
                <div class="card-body p-0">
                    @if ($todayAppointments->isEmpty())
                        <div class="text-center py-5 text-muted">
                            <i class="fa-regular fa-calendar-check fa-2x mb-2 text-secondary"></i>
                            <div>No scheduled appointments rostered for today.</div>
                        </div>
                    @else
                        <div class="table-responsive">
                            <table class="table table-hover align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th class="ps-4">Time</th>
                                        <th>Patient</th>
                                        <th>Service</th>
                                        <th>Status</th>
                                        <th>Token</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($todayAppointments as $apt)
                                        <tr>
                                            <td class="ps-4">
                                                <div class="fw-bold text-dark">
                                                    {{ \Carbon\Carbon::parse($apt->start_time)->format('h:i A') }}</div>
                                                <small class="text-muted">{{ $apt->duration_minutes }} min</small>
                                            </td>
                                            <td>
                                                <div class="fw-bold text-dark">{{ $apt->customer_name }}</div>
                                                <div class="small text-muted"><i
                                                        class="fa-solid fa-phone me-1"></i>{{ $apt->customer_phone }}</div>
                                            </td>
                                            <td>
                                                <div class="fw-semibold">{{ $apt->service->name }}</div>
                                            </td>
                                            <td>
                                                @php
                                                    $badgeClass = match ($apt->status) {
                                                        'confirmed' => 'bg-primary',
                                                        'checked_in' => 'bg-info text-dark',
                                                        'waiting' => 'bg-warning text-dark',
                                                        'serving' => 'bg-success',
                                                        'completed' => 'bg-secondary',
                                                        default => 'bg-light text-dark',
                                                    };
                                                @endphp
                                                <span
                                                    class="badge {{ $badgeClass }}">{{ strtoupper(str_replace('_', ' ', $apt->status)) }}</span>
                                            </td>
                                            <td>
                                                @if ($apt->queueToken)
                                                    <span class="badge bg-dark">{{ $apt->queueToken->token_number }}</span>
                                                @else
                                                    <span class="text-muted small">Not arrived</span>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>
@endsection
