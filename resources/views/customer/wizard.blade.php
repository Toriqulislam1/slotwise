@extends('layouts.app', ['title' => 'Book Appointment'])

@section('content')
    <div class="row justify-content-center">
        <div class="col-lg-10">
            <div class="card card-custom shadow-sm mb-4">
                <div class="card-header bg-white py-3 border-bottom">
                    <div class="d-flex align-items-center justify-content-between">
                        <div>
                            <h4 class="fw-bold text-dark mb-1">Appointment Booking Wizard</h4>
                            <p class="text-muted small mb-0">Select your preferred facility, doctor, and dynamic time slot
                            </p>
                        </div>
                        <a href="{{ route('customer.appointments') }}" class="btn btn-sm btn-outline-secondary">
                            <i class="fa-solid fa-arrow-left me-1"></i>Back to My Appointments
                        </a>
                    </div>
                </div>
                <div class="card-body p-4">
                    <form id="bookingForm" action="{{ route('customer.wizard.store') }}" method="POST">
                        @csrf
                        <input type="hidden" name="start_time" id="selectedStartTime" value="{{ old('start_time') }}"
                            required>

                        <div class="row g-4">
                            <!-- Step 1: Branch Selection -->
                            <div class="col-md-6">
                                <label class="form-label fw-bold text-dark">
                                    <span class="badge bg-primary rounded-circle me-1">1</span> Select Branch / Facility
                                </label>
                                <select name="branch_id" id="branchSelect" class="form-select form-select-lg" required>
                                    <option value="" disabled selected>-- Choose Facility --</option>
                                    @foreach ($branches as $b)
                                        <option value="{{ $b->id }}"
                                            {{ old('branch_id') == $b->id ? 'selected' : '' }}>
                                            {{ $b->name }} ({{ $b->city }})
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            <!-- Step 2: Service Selection -->
                            <div class="col-md-6">
                                <label class="form-label fw-bold text-dark">
                                    <span class="badge bg-primary rounded-circle me-1">2</span> Select Service
                                </label>
                                <select name="service_id" id="serviceSelect" class="form-select form-select-lg" required>
                                    <option value="" disabled selected>-- Choose Service --</option>
                                    @foreach ($services as $s)
                                        <option value="{{ $s->id }}" data-duration="{{ $s->duration_minutes }}"
                                            data-price="{{ $s->price }}"
                                            {{ old('service_id') == $s->id ? 'selected' : '' }}>
                                            {{ $s->name }} — {{ $s->duration_minutes }} mins
                                            (৳{{ number_format($s->price, 0) }})
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            <!-- Step 3: Provider Selection (Optional) -->
                            <div class="col-md-6">
                                <label class="form-label fw-bold text-dark">
                                    <span class="badge bg-primary rounded-circle me-1">3</span> Specialist / Doctor <span
                                        class="text-muted fw-normal">(Optional)</span>
                                </label>
                                <select name="provider_id" id="providerSelect" class="form-select">
                                    <option value="">-- Any Available Specialist --</option>
                                    @foreach ($providers as $p)
                                        <option value="{{ $p->id }}"
                                            {{ old('provider_id') == $p->id ? 'selected' : '' }}>
                                            {{ $p->name }} ({{ $p->specialization }})
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            <!-- Step 4: Date Picker -->
                            <div class="col-md-6">
                                <label class="form-label fw-bold text-dark">
                                    <span class="badge bg-primary rounded-circle me-1">4</span> Appointment Date
                                </label>
                                <input type="date" name="appointment_date" id="appointmentDate" class="form-control"
                                    min="{{ date('Y-m-d') }}" max="{{ date('Y-m-d', strtotime('+30 days')) }}"
                                    value="{{ old('appointment_date', date('Y-m-d')) }}" required>
                            </div>
                        </div>

                        <!-- Step 5: Dynamic Slot Picker -->
                        <div class="mt-4 pt-3 border-top">
                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <label class="form-label fw-bold text-dark mb-0">
                                    <span class="badge bg-primary rounded-circle me-1">5</span> Available Dynamic Slots
                                </label>
                                <button type="button" class="btn btn-sm btn-outline-primary" id="btnRefreshSlots">
                                    <i class="fa-solid fa-arrows-rotate me-1"></i>Refresh Slots
                                </button>
                            </div>

                            <div id="slotsLoader" class="text-center py-4 d-none">
                                <div class="spinner-border text-primary" role="status"></div>
                                <div class="text-muted small mt-2">Computing real-time doctor availability...</div>
                            </div>

                            <div id="slotsEmptyState" class="text-center py-4 text-muted bg-light rounded-3">
                                <i class="fa-regular fa-clock fa-2x mb-2 text-secondary"></i>
                                <div>Please select a branch, service, and date to generate real-time slots.</div>
                            </div>

                            <div id="slotsGrid" class="d-flex flex-wrap gap-2 mt-2"></div>
                            <div id="selectedSlotAlert" class="alert alert-info mt-3 d-none">
                                <i class="fa-solid fa-circle-check me-2"></i>Selected Time: <strong
                                    id="selectedSlotText"></strong>
                            </div>
                        </div>

                        <!-- Step 6: Patient Information -->
                        <div class="mt-4 pt-3 border-top">
                            <h5 class="fw-bold text-dark mb-3">Patient Information</h5>
                            <div class="row g-3">
                                <div class="col-md-4">
                                    <label class="form-label small fw-semibold">Patient Name</label>
                                    <input type="text" name="customer_name" class="form-control"
                                        value="{{ old('customer_name', auth()->user()->name) }}" required>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label small fw-semibold">Contact Phone</label>
                                    <input type="text" name="customer_phone" class="form-control"
                                        value="{{ old('customer_phone', auth()->user()->phone) }}" required>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label small fw-semibold">Email Address</label>
                                    <input type="email" name="customer_email" class="form-control"
                                        value="{{ old('customer_email', auth()->user()->email) }}">
                                </div>
                                <div class="col-12">
                                    <label class="form-label small fw-semibold">Chief Complaint / Notes <span
                                            class="text-muted">(Optional)</span></label>
                                    <textarea name="notes" class="form-control" rows="2"
                                        placeholder="Briefly describe your symptoms or visit purpose...">{{ old('notes') }}</textarea>
                                </div>
                            </div>
                        </div>

                        <!-- Submit Button -->
                        <div class="mt-4 pt-3 border-top text-end">
                            <button type="submit" id="btnSubmitBooking" class="btn btn-primary btn-lg px-5 fw-bold"
                                disabled>
                                <i class="fa-solid fa-calendar-check me-2"></i>Confirm Appointment
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const branchSelect = document.getElementById('branchSelect');
            const serviceSelect = document.getElementById('serviceSelect');
            const providerSelect = document.getElementById('providerSelect');
            const dateInput = document.getElementById('appointmentDate');
            const btnRefresh = document.getElementById('btnRefreshSlots');
            const slotsLoader = document.getElementById('slotsLoader');
            const slotsEmptyState = document.getElementById('slotsEmptyState');
            const slotsGrid = document.getElementById('slotsGrid');
            const selectedSlotInput = document.getElementById('selectedStartTime');
            const selectedSlotAlert = document.getElementById('selectedSlotAlert');
            const selectedSlotText = document.getElementById('selectedSlotText');
            const btnSubmit = document.getElementById('btnSubmitBooking');

            function fetchSlots() {
                const branchId = branchSelect.value;
                const serviceId = serviceSelect.value;
                const date = dateInput.value;
                const providerId = providerSelect.value;

                if (!branchId || !serviceId || !date) {
                    slotsEmptyState.classList.remove('d-none');
                    slotsGrid.innerHTML = '';
                    return;
                }

                slotsEmptyState.classList.add('d-none');
                slotsLoader.classList.remove('d-none');
                slotsGrid.innerHTML = '';
                selectedSlotInput.value = '';
                selectedSlotAlert.classList.add('d-none');
                btnSubmit.disabled = true;

                const params = new URLSearchParams({
                    branch_id: branchId,
                    service_id: serviceId,
                    date: date
                });
                if (providerId) {
                    params.append('provider_id', providerId);
                }

                fetch(`/api/v1/slots?${params.toString()}`)
                    .then(res => res.json())
                    .then(data => {
                        slotsLoader.classList.add('d-none');
                        if (!data.success || !data.slots || data.slots.length === 0) {
                            slotsGrid.innerHTML =
                                `<div class="alert alert-warning w-100">${data.message || 'No available slots found for this date.'}</div>`;
                            return;
                        }

                        data.slots.forEach(slot => {
                            const btn = document.createElement('button');
                            btn.type = 'button';
                            btn.className =
                                `btn btn-sm ${slot.available ? 'btn-outline-primary' : 'btn-outline-secondary disabled'} p-2 px-3 fw-semibold text-center`;
                            btn.style.minWidth = '115px';
                            btn.innerHTML =
                                `<div>${slot.formatted_start}</div><small style="font-size: 0.7rem;">${slot.available ? 'Available' : 'Booked'}</small>`;

                            if (slot.available) {
                                btn.addEventListener('click', function() {
                                    document.querySelectorAll('#slotsGrid button').forEach(
                                    b => {
                                        b.classList.remove('btn-primary', 'text-white');
                                        b.classList.add('btn-outline-primary');
                                    });
                                    btn.classList.remove('btn-outline-primary');
                                    btn.classList.add('btn-primary', 'text-white');

                                    selectedSlotInput.value = slot.start_time;
                                    selectedSlotText.textContent =
                                        `${data.date} at ${slot.formatted_start} - ${slot.formatted_end}`;
                                    selectedSlotAlert.classList.remove('d-none');
                                    btnSubmit.disabled = false;
                                });
                            }

                            slotsGrid.appendChild(btn);
                        });
                    })
                    .catch(err => {
                        slotsLoader.classList.add('d-none');
                        slotsGrid.innerHTML =
                            '<div class="alert alert-danger w-100">Failed to load dynamic slots. Please retry.</div>';
                    });
            }

            branchSelect.addEventListener('change', fetchSlots);
            serviceSelect.addEventListener('change', fetchSlots);
            providerSelect.addEventListener('change', fetchSlots);
            dateInput.addEventListener('change', fetchSlots);
            btnRefresh.addEventListener('click', fetchSlots);

            // Auto trigger if initial values present
            if (branchSelect.value && serviceSelect.value) {
                fetchSlots();
            }
        });
    </script>
@endpush
