@extends('layouts.app', ['title' => 'Live Queue Tracker'])

@section('content')
    <div class="row justify-content-center">
        <div class="col-md-8 col-lg-6">
            <div class="card card-custom shadow-lg text-center overflow-hidden">
                <div class="bg-primary text-white p-4">
                    <span class="badge bg-white text-primary fw-bold text-uppercase px-3 py-1 mb-2">Live Token Tracker</span>
                    <h2 class="display-3 fw-bold mb-0" id="tokenNumberDisplay">{{ $token->token_number }}</h2>
                    <div class="lead fw-semibold text-white-50 mt-1">{{ $token->service->name }}</div>
                    <div class="small text-white-50">{{ $token->branch->name }}</div>
                </div>

                <div class="card-body p-4">
                    <!-- Status Badge -->
                    <div class="mb-4">
                        <span id="tokenStatusBadge"
                            class="badge {{ $token->status === 'serving' ? 'bg-success' : 'bg-warning text-dark' }} fs-5 px-4 py-2 text-uppercase">
                            {{ $token->status }}
                        </span>
                        @if ($token->counter_number)
                            <div class="mt-2 fs-4 fw-bold text-success" id="counterNumberDisplay">
                                <i class="fa-solid fa-door-open me-2"></i>Proceed to {{ $token->counter_number }}
                            </div>
                        @endif
                    </div>

                    <div class="row g-3 my-3">
                        <div class="col-6">
                            <div class="p-3 bg-light rounded-3 border">
                                <div class="small text-muted fw-semibold">Patients Ahead</div>
                                <div class="display-6 fw-bold text-primary mt-1" id="tokensAheadDisplay">{{ $tokensAhead }}
                                </div>
                            </div>
                        </div>
                        <div class="col-6">
                            <div class="p-3 bg-light rounded-3 border">
                                <div class="small text-muted fw-semibold">Est. Wait Time</div>
                                <div class="display-6 fw-bold text-dark mt-1" id="estWaitDisplay">
                                    {{ max(5, $tokensAhead * $token->service->duration_minutes) }} <small
                                        class="fs-6 text-muted">min</small>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="alert alert-light border mt-4 text-start">
                        <div class="d-flex align-items-center">
                            <div class="spinner-grow spinner-grow-sm text-primary me-2" role="status"></div>
                            <span class="small text-muted">Live Auto-Syncing with Lobby Board every 4 seconds</span>
                        </div>
                    </div>

                    <a href="{{ route('customer.appointments') }}" class="btn btn-outline-secondary w-100 py-2 mt-2">
                        <i class="fa-solid fa-arrow-left me-1"></i>Back to My Appointments
                    </a>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        // Auto-refresh the live token tracker every 4 seconds
        setInterval(function() {
            location.reload();
        }, 4000);
    </script>
@endpush
