@extends('layouts.auth', ['title' => 'Sign In'])

@section('content')
<div class="row justify-content-center">
    <div class="col-md-6 col-lg-5">
        <div class="auth-card p-4 p-md-5">
            <div class="text-center mb-4">
                <a href="{{ url('/') }}" class="brand-badge mb-2">
                    <i class="fa-solid fa-calendar-check text-primary"></i> SlotWise
                </a>
                <h4 class="fw-bold text-dark mt-2">Welcome Back</h4>
                <p class="text-muted small">Sign in to manage appointments & live queues</p>
            </div>

            @if(session('success'))
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <i class="fa-solid fa-circle-check me-2"></i>{{ session('success') }}
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            @endif

            @if($errors->any())
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <i class="fa-solid fa-triangle-exclamation me-2"></i>{{ $errors->first() }}
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            @endif

            <form action="{{ route('login') }}" method="POST">
                @csrf
                <div class="mb-3">
                    <label for="email" class="form-label text-secondary small fw-semibold">Email Address</label>
                    <div class="input-group">
                        <span class="input-group-text bg-light border-end-0"><i class="fa-regular fa-envelope text-muted"></i></span>
                        <input type="email" name="email" id="email" class="form-control border-start-0 @error('email') is-invalid @enderror" value="{{ old('email') }}" required autofocus placeholder="name@example.com">
                    </div>
                </div>

                <div class="mb-3">
                    <div class="d-flex justify-content-between">
                        <label for="password" class="form-label text-secondary small fw-semibold">Password</label>
                    </div>
                    <div class="input-group">
                        <span class="input-group-text bg-light border-end-0"><i class="fa-solid fa-lock text-muted"></i></span>
                        <input type="password" name="password" id="password" class="form-control border-start-0 @error('password') is-invalid @enderror" required placeholder="••••••••">
                    </div>
                </div>

                <div class="mb-3 form-check">
                    <input type="checkbox" name="remember" class="form-check-input" id="remember">
                    <label class="form-check-label text-secondary small" for="remember">Remember this device</label>
                </div>

                <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold">
                    <i class="fa-solid fa-right-to-bracket me-2"></i>Sign In
                </button>
            </form>

            <div class="mt-4 pt-3 border-top text-center">
                <p class="small text-muted mb-0">Don't have an account? 
                    <a href="{{ route('register') }}" class="text-primary text-decoration-none fw-semibold">Register as Customer</a>
                </p>
            </div>

            <!-- Demo One-Click Role Switcher for Rapid Evaluation -->
            <div class="mt-4 pt-3 border-top bg-light p-3 rounded-3">
                <span class="d-block text-uppercase fw-bold text-muted" style="font-size: 0.72rem; letter-spacing: 0.5px;">Demo Fast Login</span>
                <div class="d-flex flex-wrap gap-1 mt-2">
                    <button type="button" class="btn btn-sm btn-outline-dark" onclick="fillDemo('superadmin@slotwise.com')">Super Admin</button>
                    <button type="button" class="btn btn-sm btn-outline-secondary" onclick="fillDemo('manager@slotwise.com')">Branch Mgr</button>
                    <button type="button" class="btn btn-sm btn-outline-info" onclick="fillDemo('reception@slotwise.com')">Reception</button>
                    <button type="button" class="btn btn-sm btn-outline-success" onclick="fillDemo('doctor1@slotwise.com')">Doctor</button>
                    <button type="button" class="btn btn-sm btn-outline-primary" onclick="fillDemo('customer@slotwise.com')">Customer</button>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    function fillDemo(email) {
        document.getElementById('email').value = email;
        document.getElementById('password').value = 'password123';
    }
</script>
@endpush
