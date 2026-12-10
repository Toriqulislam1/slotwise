@extends('layouts.auth', ['title' => 'Create Account'])

@section('content')
    <div class="row justify-content-center">
        <div class="col-md-6 col-lg-5">
            <div class="auth-card p-4 p-md-5">
                <div class="text-center mb-4">
                    <a href="{{ url('/') }}" class="brand-badge mb-2">
                        <i class="fa-solid fa-calendar-check text-primary"></i> SlotWise
                    </a>
                    <h4 class="fw-bold text-dark mt-2">Create Account</h4>
                    <p class="text-muted small">Register to book and track your appointments</p>
                </div>

                @if ($errors->any())
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        <ul class="mb-0 ps-3">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                @endif

                <form action="{{ route('register') }}" method="POST">
                    @csrf
                    <div class="mb-3">
                        <label for="name" class="form-label text-secondary small fw-semibold">Full Name</label>
                        <div class="input-group">
                            <span class="input-group-text bg-light border-end-0"><i
                                    class="fa-regular fa-user text-muted"></i></span>
                            <input type="text" name="name" id="name"
                                class="form-control border-start-0 @error('name') is-invalid @enderror"
                                value="{{ old('name') }}" required autofocus placeholder="John Doe">
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="email" class="form-label text-secondary small fw-semibold">Email Address</label>
                        <div class="input-group">
                            <span class="input-group-text bg-light border-end-0"><i
                                    class="fa-regular fa-envelope text-muted"></i></span>
                            <input type="email" name="email" id="email"
                                class="form-control border-start-0 @error('email') is-invalid @enderror"
                                value="{{ old('email') }}" required placeholder="john@example.com">
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="phone" class="form-label text-secondary small fw-semibold">Phone Number</label>
                        <div class="input-group">
                            <span class="input-group-text bg-light border-end-0"><i
                                    class="fa-solid fa-phone text-muted"></i></span>
                            <input type="text" name="phone" id="phone"
                                class="form-control border-start-0 @error('phone') is-invalid @enderror"
                                value="{{ old('phone') }}" required placeholder="+880 1711 000000">
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="password" class="form-label text-secondary small fw-semibold">Password</label>
                        <div class="input-group">
                            <span class="input-group-text bg-light border-end-0"><i
                                    class="fa-solid fa-lock text-muted"></i></span>
                            <input type="password" name="password" id="password"
                                class="form-control border-start-0 @error('password') is-invalid @enderror" required
                                placeholder="Minimum 8 characters">
                        </div>
                    </div>

                    <div class="mb-3">
                        <label for="password_confirmation" class="form-label text-secondary small fw-semibold">Confirm
                            Password</label>
                        <div class="input-group">
                            <span class="input-group-text bg-light border-end-0"><i
                                    class="fa-solid fa-lock-open text-muted"></i></span>
                            <input type="password" name="password_confirmation" id="password_confirmation"
                                class="form-control border-start-0" required placeholder="Re-type password">
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold mt-2">
                        <i class="fa-solid fa-user-plus me-2"></i>Create Account
                    </button>
                </form>

                <div class="mt-4 pt-3 border-top text-center">
                    <p class="small text-muted mb-0">Already registered?
                        <a href="{{ route('login') }}" class="text-primary text-decoration-none fw-semibold">Sign In</a>
                    </p>
                </div>
            </div>
        </div>
    </div>
@endsection
