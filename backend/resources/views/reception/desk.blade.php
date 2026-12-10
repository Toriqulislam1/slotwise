@extends('layouts.app', ['title' => 'Reception Desk POS'])

@section('content')
    <!-- Header Bar -->
    <div class="row mb-4 align-items-center">
        <div class="col-md-6">
            <h3 class="fw-bold text-dark mb-1">
                <i class="fa-solid fa-desktop text-primary me-2"></i>Reception Desk Console
            </h3>
            <p class="text-muted mb-0">
                <i class="fa-solid fa-location-dot text-danger me-1"></i>{{ $branch->name }} &bull; Today:
                <strong>{{ \Carbon\Carbon::parse($today)->format('l, F d, Y') }}</strong>
            </p>
        </div>
        <div class="col-md-6 text-md-end mt-3 mt-md-0 d-flex justify-content-md-end gap-2">
            <button type="button" class="btn btn-success fw-bold shadow-sm" data-bs-toggle="modal"
                data-bs-target="#walkinModal">
                <i class="fa-solid fa-ticket me-1"></i>New Walk-In Token
            </button>
            <button type="button" class="btn btn-primary fw-bold shadow-sm" data-bs-toggle="modal"
                data-bs-target="#callNextModal">
                <i class="fa-solid fa-bullhorn me-1"></i>Call Next Customer
            </button>
        </div>
    </div>

    <div class="row g-4">
        <!-- Left Column: Today's Scheduled Appointments & Fast Check-In -->
        <div class="col-xl-7">
            <div class="card card-custom shadow-sm h-100">
                <div class="card-header bg-white py-3 border-bottom d-flex justify-content-between align-items-center">
                    <h5 class="fw-bold text-dark mb-0">
                        <i class="fa-regular fa-calendar-check text-primary me-2"></i>Today's Booked Appointments
                    </h5>
                    <span class="badge bg-primary">{{ $todayAppointments->count() }} Total</span>
                </div>
                <div class="card-body p-3">
                    <!-- Search Box -->
                    <form action="{{ route('reception.desk') }}" method="GET" class="mb-3">
                        <div class="input-group">
                            <span class="input-group-text bg-light"><i
                                    class="fa-solid fa-magnifying-glass text-muted"></i></span>
                            <input type="text" name="search" class="form-control"
                                placeholder="Search by phone, patient name, or reference code..."
                                value="{{ $search }}">
                            @if ($search)
                                <a href="{{ route('reception.desk') }}" class="btn btn-outline-secondary">Clear</a>
                            @endif
                            <button type="submit" class="btn btn-outline-primary">Search</button>
                        </div>
                    </form>

                    @if ($todayAppointments->isEmpty())
                        <div class="text-center py-5 text-muted">
                            <i class="fa-regular fa-calendar-xmark fa-2x mb-2"></i>
                            <div>No appointments matching your criteria for today.</div>
                        </div>
                    @else
                        <div class="table-responsive" style="max-height: 550px; overflow-y: auto;">
                            <table class="table table-hover align-middle mb-0">
                                <thead class="table-light sticky-top">
                                    <tr>
                                        <th>Slot Time</th>
                                        <th>Patient & Reference</th>
                                        <th>Doctor / Service</th>
                                        <th>Status</th>
                                        <th class="text-end">Action</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($todayAppointments as $apt)
                                        <tr>
                                            <td>
                                                <div class="fw-bold text-dark">
                                                    {{ \Carbon\Carbon::parse($apt->start_time)->format('h:i A') }}
                                                </div>
                                                <small class="text-muted">{{ $apt->duration_minutes }} min</small>
                                            </td>
                                            <td>
                                                <div class="fw-bold text-dark">{{ $apt->customer_name }}</div>
                                                <div class="small text-muted"><i
                                                        class="fa-solid fa-phone me-1"></i>{{ $apt->customer_phone }}</div>
                                                <code>{{ $apt->reference_code }}</code>
                                            </td>
                                            <td>
                                                <div class="fw-semibold text-primary">{{ $apt->service->name }}</div>
                                                <div class="small text-muted">
                                                    {{ $apt->provider ? $apt->provider->name : 'Any Specialist' }}</div>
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
                                                @if ($apt->queueToken)
                                                    <div class="mt-1">
                                                        <span
                                                            class="badge bg-dark">{{ $apt->queueToken->token_number }}</span>
                                                    </div>
                                                @endif
                                            </td>
                                            <td class="text-end">
                                                @if ($apt->canBeCheckedIn() && !$apt->queueToken)
                                                    <form action="{{ route('reception.checkin', $apt->id) }}"
                                                        method="POST">
                                                        @csrf
                                                        <button type="submit" class="btn btn-sm btn-success fw-semibold">
                                                            <i class="fa-solid fa-ticket me-1"></i>Check-In
                                                        </button>
                                                    </form>
                                                @elseif($apt->queueToken)
                                                    <span class="badge bg-light text-success border">
                                                        <i class="fa-solid fa-check me-1"></i>Checked-In
                                                    </span>
                                                @else
                                                    <span class="text-muted small">—</span>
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

        <!-- Right Column: Real-Time Queue Operations -->
        <div class="col-xl-5">
            <!-- Currently Serving Card -->
            <div class="card card-custom shadow-sm mb-4 border-success">
                <div class="card-header bg-success text-white py-3 d-flex justify-content-between align-items-center">
                    <h5 class="fw-bold mb-0"><i class="fa-solid fa-bell me-2"></i>Currently Serving at Counters</h5>
                    <span class="badge bg-white text-success fw-bold">{{ $queueSnapshot['serving_count'] }} Active</span>
                </div>
                <div class="card-body p-3">
                    @if ($queueSnapshot['serving']->isEmpty())
                        <div class="text-center py-4 text-muted">
                            <i class="fa-solid fa-couch fa-2x mb-2 text-secondary"></i>
                            <div>No tokens currently being served. Click "Call Next" to invite waiting patients.</div>
                        </div>
                    @else
                        @foreach ($queueSnapshot['serving'] as $servingToken)
                            <div class="p-3 bg-light rounded-3 border mb-3">
                                <div class="d-flex justify-content-between align-items-center">
                                    <div>
                                        <span
                                            class="badge bg-primary text-uppercase">{{ $servingToken->counter_number }}</span>
                                        <h2 class="fw-bold text-success display-6 mb-0">{{ $servingToken->token_number }}
                                        </h2>
                                        <div class="fw-bold text-dark">{{ $servingToken->customer_name }}</div>
                                        <div class="small text-muted">{{ $servingToken->service->name }}</div>
                                    </div>
                                    <div class="text-end">
                                        <div class="small text-muted">Called:
                                            {{ $servingToken->called_at?->format('h:i A') }}</div>
                                        @if ($servingToken->recall_count > 0)
                                            <span class="badge bg-warning text-dark">Recall
                                                #{{ $servingToken->recall_count }}</span>
                                        @endif
                                    </div>
                                </div>
                                <div class="d-flex gap-2 mt-3 pt-2 border-top">
                                    <form action="{{ route('reception.recall', $servingToken->id) }}" method="POST"
                                        class="flex-fill">
                                        @csrf
                                        <button type="submit" class="btn btn-sm btn-outline-warning w-100 fw-semibold">
                                            <i class="fa-solid fa-volume-high me-1"></i>Recall
                                        </button>
                                    </form>
                                    <form action="{{ route('reception.complete', $servingToken->id) }}" method="POST"
                                        class="flex-fill">
                                        @csrf
                                        <button type="submit" class="btn btn-sm btn-success w-100 fw-semibold">
                                            <i class="fa-solid fa-circle-check me-1"></i>Complete
                                        </button>
                                    </form>
                                    <form action="{{ route('reception.skip', $servingToken->id) }}" method="POST"
                                        class="flex-fill">
                                        @csrf
                                        <button type="submit" class="btn btn-sm btn-outline-danger w-100 fw-semibold">
                                            <i class="fa-solid fa-forward me-1"></i>Skip
                                        </button>
                                    </form>
                                </div>
                            </div>
                        @endforeach
                    @endif
                </div>
            </div>

            <!-- Waiting Queue Card -->
            <div class="card card-custom shadow-sm">
                <div class="card-header bg-white py-3 border-bottom d-flex justify-content-between align-items-center">
                    <h5 class="fw-bold text-dark mb-0">
                        <i class="fa-solid fa-users text-warning me-2"></i>Waiting Queue (Lobby)
                    </h5>
                    <span class="badge bg-warning text-dark fw-bold">{{ $queueSnapshot['waiting_count'] }} Waiting</span>
                </div>
                <div class="card-body p-0">
                    @if ($queueSnapshot['waiting']->isEmpty())
                        <div class="text-center py-4 text-muted small">Queue is empty. No customers waiting.</div>
                    @else
                        <div class="list-group list-group-flush" style="max-height: 380px; overflow-y: auto;">
                            @foreach ($queueSnapshot['waiting'] as $waitToken)
                                <div class="list-group-item p-3 d-flex justify-content-between align-items-center">
                                    <div>
                                        <div class="d-flex align-items-center gap-2">
                                            <span class="badge bg-dark fs-6">{{ $waitToken->token_number }}</span>
                                            <span class="fw-bold text-dark">{{ $waitToken->customer_name }}</span>
                                            @if ($waitToken->priority === 1)
                                                <span class="badge bg-primary text-uppercase"
                                                    style="font-size: 0.65rem;">Booked / VIP</span>
                                            @else
                                                <span class="badge bg-light text-secondary border"
                                                    style="font-size: 0.65rem;">Walk-In</span>
                                            @endif
                                        </div>
                                        <div class="small text-muted mt-1">
                                            {{ $waitToken->service->name }} &bull; Waiting:
                                            <strong>{{ $waitToken->created_at->diffInMinutes(now()) }} min</strong>
                                        </div>
                                    </div>
                                    <div>
                                        <button type="button" class="btn btn-sm btn-outline-secondary"
                                            data-bs-toggle="modal" data-bs-target="#transferModal-{{ $waitToken->id }}">
                                            <i class="fa-solid fa-arrow-right-arrow-left"></i> Transfer
                                        </button>
                                    </div>
                                </div>

                                <!-- Transfer Modal -->
                                <div class="modal fade" id="transferModal-{{ $waitToken->id }}" tabindex="-1">
                                    <div class="modal-dialog modal-dialog-centered">
                                        <div class="modal-content">
                                            <form action="{{ route('reception.transfer', $waitToken->id) }}"
                                                method="POST">
                                                @csrf
                                                <div class="modal-header">
                                                    <h5 class="modal-title fw-bold">Transfer Token
                                                        [{{ $waitToken->token_number }}]</h5>
                                                    <button type="button" class="btn-close"
                                                        data-bs-dismiss="modal"></button>
                                                </div>
                                                <div class="modal-body text-start">
                                                    <p>Transfer <strong>{{ $waitToken->customer_name }}</strong> to another
                                                        department/service queue:</p>
                                                    <div class="mb-3">
                                                        <label class="form-label small fw-semibold">Destination
                                                            Service</label>
                                                        <select name="new_service_id" class="form-select" required>
                                                            @foreach ($services as $s)
                                                                @if ($s->id !== $waitToken->service_id)
                                                                    <option value="{{ $s->id }}">
                                                                        {{ $s->name }} ({{ $s->duration_minutes }}m)
                                                                    </option>
                                                                @endif
                                                            @endforeach
                                                        </select>
                                                    </div>
                                                </div>
                                                <div class="modal-footer">
                                                    <button type="button" class="btn btn-light"
                                                        data-bs-dismiss="modal">Cancel</button>
                                                    <button type="submit" class="btn btn-primary">Transfer Queue</button>
                                                </div>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>
        </div>
    </div>

    <!-- Modal: New Walk-In Token -->
    <div class="modal fade" id="walkinModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form action="{{ route('reception.walkin') }}" method="POST">
                    @csrf
                    <input type="hidden" name="branch_id" value="{{ $branch->id }}">
                    <div class="modal-header">
                        <h5 class="modal-title fw-bold"><i class="fa-solid fa-ticket text-success me-2"></i>Issue Walk-In
                            Token</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label small fw-semibold">Customer / Patient Name</label>
                            <input type="text" name="customer_name" class="form-control" required
                                placeholder="e.g. Michael Scott">
                        </div>
                        <div class="mb-3">
                            <label class="form-label small fw-semibold">Phone Number</label>
                            <input type="text" name="customer_phone" class="form-control"
                                placeholder="+880 1711 000000">
                        </div>
                        <div class="mb-3">
                            <label class="form-label small fw-semibold">Requested Service</label>
                            <select name="service_id" class="form-select" required>
                                @foreach ($services as $s)
                                    <option value="{{ $s->id }}">{{ $s->name }} —
                                        ৳{{ number_format($s->price, 0) }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label small fw-semibold">Preferred Doctor <span
                                    class="text-muted">(Optional)</span></label>
                            <select name="provider_id" class="form-select">
                                <option value="">-- Any Available Specialist --</option>
                                @foreach ($providers as $p)
                                    <option value="{{ $p->id }}">{{ $p->name }} ({{ $p->specialization }})
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Close</button>
                        <button type="submit" class="btn btn-success fw-bold">Generate Token</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Modal: Call Next Customer -->
    <div class="modal fade" id="callNextModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <form action="{{ route('reception.callNext') }}" method="POST">
                    @csrf
                    <input type="hidden" name="branch_id" value="{{ $branch->id }}">
                    <div class="modal-header">
                        <h5 class="modal-title fw-bold"><i class="fa-solid fa-bullhorn text-primary me-2"></i>Call Next
                            Customer</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label small fw-semibold">Assigned Counter / Room</label>
                            <select name="counter_number" class="form-select" required>
                                <option value="Counter 1">Counter 1 (General)</option>
                                <option value="Counter 2">Counter 2 (Inquiries)</option>
                                <option value="Consultation Room 101">Consultation Room 101 (Cardiology)</option>
                                <option value="Dental Suite 202">Dental Suite 202 (Dental)</option>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label small fw-semibold">Filter Service Queue</label>
                            <select name="service_id" class="form-select">
                                <option value="">-- All Waiting Services (By Priority) --</option>
                                @foreach ($services as $s)
                                    <option value="{{ $s->id }}">{{ $s->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary fw-bold">Call Customer Now</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection
