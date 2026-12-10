<?php

namespace App\Http\Controllers\Customer;

use App\Exceptions\SlotAlreadyBookedException;
use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\Branch;
use App\Models\QueueToken;
use App\Models\Service;
use App\Models\ServiceProvider;
use App\Services\AppointmentBookingService;
use App\Services\QueueManagementService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class CustomerPortalController extends Controller
{
    public function __construct(
        protected AppointmentBookingService $bookingService,
        protected QueueManagementService $queueService
    ) {}

    /**
     * Customer Dashboard: List my upcoming & past appointments, and active queue tokens.
     */
    public function index(): View
    {
        $user = Auth::user();

        $upcomingAppointments = Appointment::with(['branch', 'service', 'provider.user', 'queueToken'])
            ->where('customer_id', $user->id)
            ->whereDate('appointment_date', '>=', now()->toDateString())
            ->whereNotIn('status', [Appointment::STATUS_CANCELLED, Appointment::STATUS_COMPLETED])
            ->orderBy('appointment_date', 'asc')
            ->orderBy('start_time', 'asc')
            ->get();

        $pastAppointments = Appointment::with(['branch', 'service', 'provider.user'])
            ->where('customer_id', $user->id)
            ->where(function ($q) {
                $q->whereDate('appointment_date', '<', now()->toDateString())
                    ->orWhereIn('status', [Appointment::STATUS_CANCELLED, Appointment::STATUS_COMPLETED]);
            })
            ->orderBy('appointment_date', 'desc')
            ->orderBy('start_time', 'desc')
            ->paginate(10);

        $activeTokens = QueueToken::with(['service', 'branch'])
            ->where(function ($q) use ($user) {
                $q->where('customer_id', $user->id)
                    ->orWhere('customer_phone', $user->phone);
            })
            ->where('token_date', now()->toDateString())
            ->whereIn('status', [QueueToken::STATUS_WAITING, QueueToken::STATUS_SERVING])
            ->get();

        return view('customer.appointments', compact('upcomingAppointments', 'pastAppointments', 'activeTokens'));
    }

    /**
     * Interactive Multi-Step Appointment Booking Wizard.
     */
    public function bookingWizard(): View
    {
        $branches = Branch::where('is_active', true)->with('services')->get();
        $services = Service::where('is_active', true)->get();
        $providers = ServiceProvider::where('is_active', true)->with(['user', 'services'])->get();

        return view('customer.wizard', compact('branches', 'services', 'providers'));
    }

    /**
     * Store appointment booking submitted from wizard.
     */
    public function storeBooking(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'branch_id' => ['required', 'integer', 'exists:branches,id'],
            'service_id' => ['required', 'integer', 'exists:services,id'],
            'provider_id' => ['nullable', 'integer', 'exists:service_providers,id'],
            'appointment_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'start_time' => ['required', 'string'],
            'customer_name' => ['required', 'string', 'max:150'],
            'customer_phone' => ['required', 'string', 'max:30'],
            'customer_email' => ['nullable', 'email', 'max:150'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $validated['customer_id'] = Auth::id();
            $validated['booking_source'] = 'online';

            $appointment = $this->bookingService->bookAppointment($validated, Auth::user());

            return redirect()->route('customer.appointments')
                ->with('success', "Appointment booked successfully! Your reference code is [{$appointment->reference_code}].");
        } catch (SlotAlreadyBookedException $e) {
            return back()->withInput()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            return back()->withInput()->with('error', 'Unable to book appointment: '.$e->getMessage());
        }
    }

    /**
     * Cancel an appointment.
     */
    public function cancelBooking(Appointment $appointment, Request $request): RedirectResponse
    {
        // Authorize: customer can only cancel their own appointment
        if ($appointment->customer_id !== Auth::id()) {
            abort(403, 'Unauthorized action.');
        }

        $validated = $request->validate([
            'cancellation_reason' => ['required', 'string', 'max:255'],
        ]);

        try {
            $this->bookingService->cancelAppointment($appointment, $validated['cancellation_reason'], Auth::user());

            return redirect()->route('customer.appointments')
                ->with('success', "Appointment [{$appointment->reference_code}] has been cancelled.");
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
    }

    /**
     * Customer Live Queue Tracker screen.
     */
    public function liveQueueTracker(QueueToken $token): View
    {
        $branchSnapshot = $this->queueService->getLiveQueueSnapshot($token->branch_id);

        // Count tokens waiting ahead of this token
        $tokensAhead = QueueToken::where('branch_id', $token->branch_id)
            ->where('token_date', $token->token_date)
            ->where('status', QueueToken::STATUS_WAITING)
            ->where('daily_sequence', '<', $token->daily_sequence)
            ->count();

        return view('customer.live_queue', compact('token', 'branchSnapshot', 'tokensAhead'));
    }
}
