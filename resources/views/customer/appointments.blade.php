@extends('layouts.app', ['title' => 'My Appointments & Queues'])

@section('content')
    <div class="row mb-4 align-items-center">
        <div class="col-md-8">
            <h3 class="fw-bold text-dark mb-1">My Appointments & Tokens</h3>
            <p class="text-muted mb-0">Track your scheduled visits and live queue tokens</p>
        </div>
        <div class="col-md-4 text-md-end mt-3 mt-md-0">
            <a href="{{ route('customer.wizard') }}" class="btn btn-primary px-4 py-2 shadow-sm fw-semibold">
                <i class="fa-solid fa-plus me-2"></i>Book New Appointment
            </a>
        </div>
    </div>

    <!-- Active Queue Tokens Banner (If Checked In / Waiting Today) -->
    @if ($activeTokens->isNotEmpty())
        <div class="mb-4">
            <div class="card border-0 shadow-sm"
                style="background: linear-gradient(135deg, #0284c7 0%, #0369a1 100%); color: #fff; border-radius: 1rem;">
                <div class="card-body p-4">
                    <div class="row align-items-center">
                        <div class="col-md-8">
                            <span class="badge bg-white text-primary px-3 py-2 fw-bold text-uppercase mb-2">Live Queue
                                Active</span>
                            <h4 class="fw-bold mb-1">You Have an Active Queue Token Today</h4>
                            <p class="text-white-50 mb-0">Please keep an eye on the live queue tracker as your turn
                                approaches.</p>
                        </div>
                        <div class="col-md-4 text-md-end mt-3 mt-md-0">
                            @foreach ($activeTokens as $t)
                                <div
                                    class="d-inline-block bg-white text-dark p-3 rounded-3 shadow-sm text-center me-2 mb-2">
                                    <div class="small text-muted fw-bold">{{ $t->service->name }}</div>
                                    <div class="display-6 fw-bold text-primary my-1">{{ $t->token_number }}</div>
                                    <span
                                        class="badge {{ $t->status === 'serving' ? 'bg-success' : 'bg-warning text-dark' }} px-2 py-1">{{ strtoupper($t->status) }}</span>
                                    <div class="mt-2">
                                        <a href="{{ route('customer.queue.track', $t->id) }}"
                                            class="btn btn-sm btn-outline-primary w-100">
                                            <i class="fa-solid fa-satellite-dish me-1"></i>Track Turn
                                        </a>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>
        </div>
    @endif

    <!-- Upcoming Appointments Section -->
    <div class="card card-custom mb-4">
        <div class="card-header bg-white py-3 border-bottom d-flex justify-content-between align-items-center">
            <h5 class="fw-bold text-dark mb-0"><i class="fa-regular fa-calendar-check text-primary me-2"></i>Upcoming
                Appointments</h5>
            <span class="badge bg-primary rounded-pill">{{ $upcomingAppointments->count() }} Scheduled</span>
        </div>
        <div class="card-body p-0">
            @if ($upcomingAppointments->isEmpty())
                <div class="text-center py-5">
                    <div class="text-muted mb-3"><i class="fa-regular fa-calendar-xmark fa-3x"></i></div>
                    <h5 class="fw-bold text-dark">No upcoming appointments scheduled</h5>
                    <p class="text-muted small">Ready to see a doctor or consultant? Book an available slot now.</p>
                    <a href="{{ route('customer.wizard') }}" class="btn btn-sm btn-outline-primary mt-2">Book an
                        Appointment</a>
                </div>
            @else
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th class="ps-4">Reference</th>
                                <th>Date & Time</th>
                                <th>Facility & Service</th>
                                <th>Doctor / Specialist</th>
                                <th>Status</th>
                                <th>Queue Token</th>
                                <th class="text-end pe-4">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($upcomingAppointments as $apt)
                                <tr>
                                    <td class="ps-4 fw-bold text-dark">
                                        <code>{{ $apt->reference_code }}</code>
                                    </td>
                                    <td>
                                        <div class="fw-semibold text-dark">{{ $apt->appointment_date->format('D, M d, Y') }}
                                        </div>
                                        <span class="badge bg-light text-secondary border">
                                            <i
                                                class="fa-regular fa-clock me-1"></i>{{ \Carbon\Carbon::parse($apt->start_time)->format('h:i A') }}
                                            - {{ \Carbon\Carbon::parse($apt->end_time)->format('h:i A') }}
                                        </span>
                                    </td>
                                    <td>
                                        <div class="fw-bold text-dark">{{ $apt->service->name }}</div>
                                        <div class="small text-muted"><i
                                                class="fa-solid fa-location-dot me-1"></i>{{ $apt->branch->name }}</div>
                                    </td>
                                    <td>
                                        <div class="fw-semibold">
                                            {{ $apt->provider ? $apt->provider->name : 'Any Specialist' }}</div>
                                        <div class="small text-muted">{{ $apt->provider?->room_number ?? 'Room TBA' }}
                                        </div>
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
                                            class="badge {{ $badgeClass }} px-2 py-1 text-uppercase">{{ str_replace('_', ' ', $apt->status) }}</span>
                                    </td>
                                    <td>
                                        @if ($apt->queueToken)
                                            <a href="{{ route('customer.queue.track', $apt->queueToken->id) }}"
                                                class="badge bg-dark text-decoration-none py-1 px-2">
                                                <i class="fa-solid fa-ticket me-1"></i>{{ $apt->queueToken->token_number }}
                                            </a>
                                        @else
                                            <span class="text-muted small">Available upon arrival</span>
                                        @endif
                                    </td>
                                    <td class="text-end pe-4">
                                        @if ($apt->canBeCancelled())
                                            <button type="button" class="btn btn-sm btn-outline-danger"
                                                data-bs-toggle="modal" data-bs-target="#cancelModal-{{ $apt->id }}">
                                                <i class="fa-solid fa-ban me-1"></i>Cancel
                                            </button>

                                            <!-- Cancel Modal -->
                                            <div class="modal fade" id="cancelModal-{{ $apt->id }}" tabindex="-1">
                                                <div class="modal-dialog modal-dialog-centered">
                                                    <div class="modal-content">
                                                        <form
                                                            action="{{ route('customer.appointments.cancel', $apt->id) }}"
                                                            method="POST">
                                                            @csrf
                                                            <div class="modal-header">
                                                                <h5 class="modal-title fw-bold">Cancel Appointment</h5>
                                                                <button type="button" class="btn-close"
                                                                    data-bs-dismiss="modal"></button>
                                                            </div>
                                                            <div class="modal-body text-start">
                                                                <p>Are you sure you want to cancel your appointment for
                                                                    <strong>{{ $apt->service->name }}</strong> on
                                                                    <strong>{{ $apt->appointment_date->format('M d, Y') }}
                                                                        at
                                                                        {{ \Carbon\Carbon::parse($apt->start_time)->format('h:i A') }}</strong>?
                                                                </p>
                                                                <div class="mb-3">
                                                                    <label class="form-label small fw-semibold">Reason for
                                                                        Cancellation</label>
                                                                    <input type="text" name="cancellation_reason"
                                                                        class="form-control" required
                                                                        placeholder="e.g. Rescheduled work, feeling better">
                                                                </div>
                                                            </div>
                                                            <div class="modal-footer">
                                                                <button type="button" class="btn btn-light"
                                                                    data-bs-dismiss="modal">Keep Appointment</button>
                                                                <button type="submit" class="btn btn-danger">Confirm
                                                                    Cancellation</button>
                                                            </div>
                                                        </form>
                                                    </div>
                                                </div>
                                            </div>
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

    <!-- Past History Section -->
    <div class="card card-custom">
        <div class="card-header bg-white py-3 border-bottom">
            <h5 class="fw-bold text-dark mb-0"><i class="fa-solid fa-clock-rotate-left text-muted me-2"></i>Past History
            </h5>
        </div>
        <div class="card-body p-0">
            @if ($pastAppointments->isEmpty())
                <div class="text-center py-4 text-muted small">No past appointments found.</div>
            @else
                <div class="table-responsive">
                    <table class="table table-sm table-hover align-middle mb-0 text-muted">
                        <thead class="table-light">
                            <tr>
                                <th class="ps-4">Reference</th>
                                <th>Date & Time</th>
                                <th>Service</th>
                                <th>Doctor</th>
                                <th>Final Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($pastAppointments as $past)
                                <tr>
                                    <td class="ps-4"><code>{{ $past->reference_code }}</code></td>
                                    <td>{{ $past->appointment_date->format('M d, Y') }}
                                        ({{ \Carbon\Carbon::parse($past->start_time)->format('h:i A') }})</td>
                                    <td>{{ $past->service->name }}</td>
                                    <td>{{ $past->provider?->name ?? 'N/A' }}</td>
                                    <td>
                                        <span
                                            class="badge {{ $past->status === 'completed' ? 'bg-secondary' : 'bg-light text-danger border' }}">
                                            {{ ucfirst($past->status) }}
                                        </span>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="p-3 border-top">
                    {{ $pastAppointments->links() }}
                </div>
            @endif
        </div>
    </div>
@endsection
