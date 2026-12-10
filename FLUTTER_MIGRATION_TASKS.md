# SlotWise — Flutter Web Frontend Migration Task List

This document tracks the phase-by-phase migration from the legacy Laravel Blade frontend to a simple, clean **Flutter Web** frontend backed by the existing Laravel REST API.

## Architecture Principles (Keep It Simple)
- **Clear separation:**
  - `backend/` — Laravel 13 JSON API (reusing existing `app/Services/*` business logic + Laravel Sanctum token auth).
  - `frontend/` — Flutter Web app using standard Material 3 widgets and minimal dependencies (`http`, `shared_preferences`).
- **One phase per chat:** Complete and verify each phase before moving to the next.
- **No over-engineering:** Simple folder layout (`services/`, `models/`, `screens/`, `widgets/`), plain JSON models, and straightforward state management.

---

## Phase 0: Repository Separation & Planning
- [x] Stop local Blade dev server
- [x] Move existing Laravel application into `backend/`
- [x] Create `frontend/` directory for Flutter Web
- [x] Configure root `.gitignore`, `backend/.gitignore`, and `.mcp.json`
- [x] Verify Laravel runs from `backend/` (`php artisan route:list`)
- [x] Create this phase-by-phase task list (`FLUTTER_MIGRATION_TASKS.md`)

---

## Phase 1: Backend API Foundation & Authentication
*Goal: Make `backend/` ready for Flutter Web requests and Sanctum token authentication.*

- [x] Publish and configure `backend/config/cors.php` to allow Flutter Web dev origins (`localhost` / `127.0.0.1`)
- [x] Update `backend/app/Http/Middleware/EnsureUserIsActive.php` so API requests return JSON `403` instead of a web redirect
- [x] Create `Api\AuthController` with Sanctum token endpoints in `backend/routes/api.php`:
  - [x] `POST /api/v1/auth/login` (returns Bearer token + user profile + roles)
  - [x] `POST /api/v1/auth/register` (creates active Customer + returns Bearer token)
  - [x] `POST /api/v1/auth/logout` (revokes current access token)
  - [x] `GET /api/v1/auth/me` (returns authenticated user + roles + branch info)
- [x] Configure `backend/phpunit.xml` for SQLite in-memory tests (or verify test DB setup) so tests run cleanly without MySQL
- [x] Write PHPUnit feature tests for the Auth API endpoints and run `php artisan test`

---

## Phase 2: Flutter Web App Scaffold & Auth Screens
*Goal: Initialize `frontend/` as a working Flutter Web app with Login, Register, Logout, and role-based shell.*

- [x] Run `flutter create --platforms=web .` inside `frontend/`
- [x] Add minimal dependencies to `frontend/pubspec.yaml` (`http`, `shared_preferences`)
- [x] Create simple core layer in `frontend/lib/`:
  - [x] `config/api_config.dart` (configurable API base URL, default `http://127.0.0.1:8000/api/v1`)
  - [x] `services/api_client.dart` (GET/POST helpers, Bearer token header, error handling)
  - [x] `services/auth_service.dart` (login, register, logout, restore saved session)
  - [x] `models/user_model.dart`
- [x] Build Auth UI screens:
  - [x] Login screen (email/password + optional quick-fill buttons for seeded demo roles)
  - [x] Register screen (name, email, phone, password, confirm password)
- [x] Build simple role-aware App Shell (top bar / navigation drawer showing only tabs allowed for the logged-in role + logout button)
- [x] Verify end-to-end login, session restore, and logout in Flutter Web preview

---

## Phase 3: Public Live Display Board
*Goal: Port the public lobby queue monitor (no login required).*

- [ ] **Backend (`backend/`):**
  - [ ] `GET /api/v1/branches` (public list of active branches)
  - [ ] `GET /api/v1/display/{branch}` (JSON snapshot from `QueueManagementService::getLiveQueueSnapshot`)
- [ ] **Frontend (`frontend/`):**
  - [ ] Public Display Board screen accessible without login (link from Login screen + branch selector)
  - [ ] Shows currently serving tokens (token number, counter/room, service) and waiting queue list + summary counts
  - [ ] Auto-refresh every 5–10 seconds with `Timer.periodic`
- [ ] Verify display board updates live when tokens change

---

## Phase 4: Customer Portal (Appointments, Booking Wizard & Queue Tracker)
*Goal: Replace all customer Blade screens with Flutter Web screens.*

- [ ] **Backend (`backend/`):**
  - [ ] `GET /api/v1/customer/appointments` (upcoming appointments, past appointments, today's active tokens)
  - [ ] `GET /api/v1/customer/booking-options` (active branches, services, providers)
  - [ ] Reuse existing `GET /api/v1/slots` for available slot lookup
  - [ ] `POST /api/v1/customer/appointments` (book via `AppointmentBookingService`)
  - [ ] `POST /api/v1/customer/appointments/{appointment}/cancel` (cancel own appointment with reason)
  - [ ] `GET /api/v1/customer/queue/{token}` (token status, tokens ahead, live branch snapshot)
  - [ ] Add PHPUnit feature tests for Customer API endpoints
- [ ] **Frontend (`frontend/`):**
  - [ ] My Appointments screen (active tokens banner, upcoming list with cancel dialog, past history)
  - [ ] Booking Wizard screen (choose branch → service → optional provider → date → tap available slot → confirm details)
  - [ ] Live Queue Tracker screen (token status, tokens ahead, auto-refresh polling)
- [ ] Verify full customer flow (book → view → track → cancel)

---

## Phase 5: Reception Speed-Desk Console
*Goal: Replace `reception/desk.blade.php` with a fast single-page Flutter Web console.*

- [ ] **Backend (`backend/`):**
  - [ ] Role-protected routes (`Receptionist|Super Admin|Admin|Branch Manager`):
    - [ ] `GET /api/v1/reception/desk` (today's appointments with search filter, live queue snapshot, branches/services/providers)
    - [ ] `POST /api/v1/reception/walkin`
    - [ ] `POST /api/v1/reception/checkin/{appointment}`
    - [ ] `POST /api/v1/reception/call-next`
    - [ ] `POST /api/v1/reception/skip/{token}`
    - [ ] `POST /api/v1/reception/recall/{token}`
    - [ ] `POST /api/v1/reception/complete/{token}`
    - [ ] `POST /api/v1/reception/transfer/{token}`
  - [ ] Add PHPUnit feature tests for Reception API endpoints
- [ ] **Frontend (`frontend/`):**
  - [ ] Reception Desk screen with branch switcher and live refresh
  - [ ] Today's appointments search + one-click Check-In button
  - [ ] Walk-in token quick modal/form
  - [ ] Counter controls (counter name, Call Next, Recall, Skip, Complete, Transfer service dialog)
- [ ] Verify walk-in, check-in, call-next, recall, skip, transfer, and complete flows

---

## Phase 6: Service Provider Queue Console
*Goal: Replace `provider/queue.blade.php` for doctors/specialists.*

- [ ] **Backend (`backend/`):**
  - [ ] Role-protected routes (`Service Provider|Super Admin`):
    - [ ] `GET /api/v1/provider/queue` (provider profile, today's appointments, currently serving patient, waiting queue)
    - [ ] `POST /api/v1/provider/call-next`
    - [ ] `POST /api/v1/provider/complete/{token}`
  - [ ] Add PHPUnit feature tests for Provider API endpoints
- [ ] **Frontend (`frontend/`):**
  - [ ] Provider Console screen showing currently serving patient card (with Complete button), waiting queue list (with Call Next button), and today's schedule
- [ ] Verify provider call-next and complete workflow

---

## Phase 7: Admin Dashboard & Executive Reports
*Goal: Replace `admin/dashboard.blade.php` and `admin/reports/index.blade.php`.*

- [ ] **Backend (`backend/`):**
  - [ ] Role-protected routes (`Super Admin|Admin|Branch Manager`):
    - [ ] `GET /api/v1/admin/dashboard` (KPIs, branch filter, branch/service/provider breakdowns, recent appointments)
    - [ ] `GET /api/v1/admin/reports` (filtered paginated appointments + KPI summary + avg wait/service time)
    - [ ] `GET /api/v1/admin/reports/export` (CSV export stream)
  - [ ] Add PHPUnit feature tests for Admin & Report API endpoints
- [ ] **Frontend (`frontend/`):**
  - [ ] Admin Dashboard screen (branch dropdown filter, KPI summary cards, branch/service/provider tables, recent appointments)
  - [ ] Reports screen (date range + branch/service/provider/status filters, KPI strip, paginated table, Export CSV download button)
- [ ] Verify dashboard metrics, report filters, and CSV export

---

## Phase 8: Remove Legacy Blade Frontend & Final Verification
*Goal: Decommission old Blade views/routes and verify the complete app.*

- [ ] Remove legacy Blade views under `backend/resources/views/`
- [ ] Remove legacy web-only controllers (`AuthController`, `CustomerPortalController`, `ReceptionController`, `ProviderConsoleController`, `AdminDashboardController`, `ReportController`, `QueueDisplayController`)
- [ ] Simplify `backend/routes/web.php` to a minimal API status JSON response (or health endpoint)
- [ ] Remove unused Vite/frontend assets (`backend/package.json`, `backend/vite.config.js`, `backend/resources/css`, `backend/resources/js`) if no longer needed
- [ ] Update/clean legacy web tests (`backend/tests/Feature/AuthTest.php`, `ExampleTest.php`) to reflect the API-only backend
- [ ] Run full verification:
  - [ ] `cd backend && vendor/bin/pint --dirty --format agent`
  - [ ] `cd backend && php artisan test`
  - [ ] `cd frontend && flutter analyze`
  - [ ] `cd frontend && flutter build web`
- [ ] Launch `backend` (`php artisan serve`) and `frontend` (`flutter run -d web-server`) for final end-to-end preview
