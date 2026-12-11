<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'Dashboard' }} | SlotWise</title>
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- FontAwesome 6 -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" rel="stylesheet">
    <style>
        :root {
            --primary-color: #0284c7;
            --primary-dark: #0369a1;
            --dark-bg: #0f172a;
            --sidebar-bg: #1e293b;
        }

        body {
            background-color: #f8fafc;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif;
            color: #334155;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }

        .navbar-custom {
            background-color: #ffffff;
            border-bottom: 1px solid #e2e8f0;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.03);
        }

        .brand-logo {
            font-size: 1.35rem;
            font-weight: 700;
            color: var(--primary-color);
            display: inline-flex;
            align-items: center;
            gap: 8px;
            text-decoration: none;
        }

        .nav-link {
            font-weight: 500;
            color: #475569;
            padding: 0.5rem 0.85rem;
            border-radius: 0.375rem;
            transition: all 0.15s ease;
        }

        .nav-link:hover,
        .nav-link.active {
            color: var(--primary-color);
            background-color: #f0f9ff;
        }

        .card-custom {
            border: 1px solid #e2e8f0;
            border-radius: 0.75rem;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.04);
            background: #ffffff;
        }

        .badge-role {
            font-size: 0.75rem;
            padding: 0.25rem 0.5rem;
            border-radius: 0.375rem;
            font-weight: 600;
        }

        .btn-primary {
            background-color: var(--primary-color);
            border-color: var(--primary-color);
        }

        .btn-primary:hover {
            background-color: var(--primary-dark);
            border-color: var(--primary-dark);
        }
    </style>
    @stack('styles')
</head>

<body>
    <!-- Top Navigation Bar -->
    <nav class="navbar navbar-expand-lg navbar-custom sticky-top py-2">
        <div class="container-fluid px-4">
            <a class="brand-logo" href="{{ url('/') }}">
                <i class="fa-solid fa-calendar-check text-primary"></i>
                <span>SlotWise</span>
            </a>

            <button class="navbar-toggler" type="button" data-bs-dismiss="collapse" data-bs-target="#topNav">
                <span class="navbar-toggler-icon"></span>
            </button>

            <div class="collapse navbar-collapse" id="topNav">
                <ul class="navbar-nav me-auto mb-2 mb-lg-0 ms-lg-4">
                    @auth
                        @if (auth()->user()->hasAnyRole(['Super Admin', 'Admin', 'Branch Manager']))
                            <li class="nav-item">
                                <a class="nav-link {{ request()->routeIs('admin.dashboard') ? 'active' : '' }}"
                                    href="{{ route('admin.dashboard') }}">
                                    <i class="fa-solid fa-chart-line me-1"></i> Admin Dashboard
                                </a>
                            </li>
                            <li class="nav-item">
                                <a class="nav-link {{ request()->routeIs('admin.reports.*') ? 'active' : '' }}"
                                    href="{{ route('admin.reports.index') }}">
                                    <i class="fa-solid fa-file-invoice me-1"></i> Reports & Analytics
                                </a>
                            </li>
                        @endif

                        @if (auth()->user()->hasAnyRole(['Super Admin', 'Admin', 'Receptionist']))
                            <li class="nav-item">
                                <a class="nav-link {{ request()->routeIs('reception.desk') ? 'active' : '' }}"
                                    href="{{ route('reception.desk') }}">
                                    <i class="fa-solid fa-desktop me-1"></i> Reception Desk POS
                                </a>
                            </li>
                        @endif

                        @if (auth()->user()->hasAnyRole(['Super Admin', 'Admin', 'Service Provider']))
                            <li class="nav-item">
                                <a class="nav-link {{ request()->routeIs('provider.queue') ? 'active' : '' }}"
                                    href="{{ route('provider.queue') }}">
                                    <i class="fa-solid fa-user-doctor me-1"></i> Provider Console
                                </a>
                            </li>
                        @endif

                        <li class="nav-item">
                            <a class="nav-link {{ request()->routeIs('customer.appointments') ? 'active' : '' }}"
                                href="{{ route('customer.appointments') }}">
                                <i class="fa-regular fa-calendar-days me-1"></i> My Appointments
                            </a>
                        </li>
                        <li class="nav-item">
                            <a class="nav-link text-primary fw-semibold" href="{{ route('customer.wizard') }}">
                                <i class="fa-solid fa-plus-circle me-1"></i> Book Appointment
                            </a>
                        </li>
                    @endauth
                </ul>

                <ul class="navbar-nav ms-auto align-items-center">
                    <!-- Public Queue Screen link -->
                    <li class="nav-item me-3">
                        <a href="{{ route('display.board', ['branch' => auth()->user()->branch_id ?? 1]) }}"
                            target="_blank" class="btn btn-sm btn-outline-dark">
                            <i class="fa-solid fa-tv me-1"></i> Live Display Board
                        </a>
                    </li>

                    @auth
                        <li class="nav-item dropdown">
                            <a class="nav-link dropdown-toggle d-flex align-items-center gap-2" href="#"
                                role="button" data-bs-toggle="dropdown">
                                <div class="bg-primary text-white rounded-circle d-flex align-items-center justify-content-center"
                                    style="width: 32px; height: 32px; font-weight: bold; font-size: 0.85rem;">
                                    {{ strtoupper(substr(auth()->user()->name, 0, 1)) }}
                                </div>
                                <div class="text-start d-none d-md-block">
                                    <div class="small fw-bold text-dark lh-1">{{ auth()->user()->name }}</div>
                                    <span
                                        class="badge bg-light text-primary border badge-role">{{ auth()->user()->roles->first()->name ?? 'User' }}</span>
                                </div>
                            </a>
                            <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                                <li class="px-3 py-2 border-bottom">
                                    <div class="small fw-bold text-dark">{{ auth()->user()->name }}</div>
                                    <div class="text-muted small">{{ auth()->user()->email }}</div>
                                    @if (auth()->user()->branch)
                                        <div class="small text-primary mt-1"><i
                                                class="fa-solid fa-location-dot me-1"></i>{{ auth()->user()->branch->name }}
                                        </div>
                                    @endif
                                </li>
                                <li>
                                    <form action="{{ route('logout') }}" method="POST">
                                        @csrf
                                        <button type="submit" class="dropdown-item text-danger py-2">
                                            <i class="fa-solid fa-right-from-bracket me-2"></i>Sign Out
                                        </button>
                                    </form>
                                </li>
                            </ul>
                        </li>
                    @else
                        <li class="nav-item">
                            <a href="{{ route('login') }}" class="btn btn-sm btn-primary">Sign In</a>
                        </li>
                    @endauth
                </ul>
            </div>
        </div>
    </nav>

    <!-- Main Content Container -->
    <main class="flex-grow-1 py-4">
        <div class="container-fluid px-4">
            @if (session('success'))
                <div class="alert alert-success alert-dismissible fade show shadow-sm" role="alert">
                    <i class="fa-solid fa-circle-check me-2"></i>{{ session('success') }}
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            @endif

            @if (session('error'))
                <div class="alert alert-danger alert-dismissible fade show shadow-sm" role="alert">
                    <i class="fa-solid fa-triangle-exclamation me-2"></i>{{ session('error') }}
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            @endif

            @yield('content')
        </div>
    </main>

    <!-- Footer -->
    <footer class="bg-white border-top py-3 mt-auto text-center text-muted small">
        <div class="container">
            <span>SlotWise &copy; {{ date('Y') }} — Enterprise Slot-Wise Appointment & Queue Management
                Platform</span>
        </div>
    </footer>

    <!-- Bootstrap 5 Bundle JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
    @stack('scripts')
</body>

</html>
