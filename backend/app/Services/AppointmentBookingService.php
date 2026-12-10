<?php

namespace App\Services;

use App\Exceptions\SlotAlreadyBookedException;
use App\Models\Appointment;
use App\Models\AppointmentStatusHistory;
use App\Models\Branch;
use App\Models\ProviderLeave;
use App\Models\QueueToken;
use App\Models\Service;
use App\Models\ServiceProvider;
use App\Models\User;
use App\Notifications\AppointmentCancelledNotification;
use App\Notifications\AppointmentConfirmedNotification;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

class AppointmentBookingService
{
    /**
     * Atomically books an appointment with pessimistic locking to guarantee zero double bookings.
     *
     * @throws SlotAlreadyBookedException
     */
    public function bookAppointment(array $data, ?User $actor = null): Appointment
    {
        $branchId = (int) $data['branch_id'];
        $serviceId = (int) $data['service_id'];
        $appointmentDate = $data['appointment_date'];
        $startTime = Carbon::parse($data['start_time'])->format('H:i:s');

        $branch = Branch::findOrFail($branchId);
        $service = Service::findOrFail($serviceId);

        $durationMinutes = $service->duration_minutes;
        $endTime = Carbon::parse($startTime)->addMinutes($durationMinutes)->format('H:i:s');

        // Resolve Provider
        $providerId = ! empty($data['provider_id']) ? (int) $data['provider_id'] : null;

        return DB::transaction(function () use (

            $branchId,
            $serviceId,
            $providerId,
            $appointmentDate,
            $startTime,
            $endTime,
            $durationMinutes,
            $data,
            $actor
        ) {
            // If provider not selected, automatically find an available provider for this slot
            if (! $providerId) {
                $eligibleProviders = ServiceProvider::where('is_active', true)
                    ->whereHas('branches', fn ($q) => $q->where('branches.id', $branchId))
                    ->whereHas('services', fn ($q) => $q->where('services.id', $serviceId))
                    ->get();

                if ($eligibleProviders->isEmpty()) {
                    throw new SlotAlreadyBookedException('No active service providers are available for this service.');
                }

                $assignedProviderId = null;
                foreach ($eligibleProviders as $provider) {
                    $hasCollision = Appointment::where('branch_id', $branchId)
                        ->where('provider_id', $provider->id)
                        ->whereDate('appointment_date', $appointmentDate)
                        ->whereNotIn('status', [Appointment::STATUS_CANCELLED, Appointment::STATUS_NO_SHOW])
                        ->where(function ($q) use ($startTime, $endTime) {
                            $q->where('start_time', '<', $endTime)
                                ->where('end_time', '>', $startTime);
                        })
                        ->lockForUpdate()
                        ->exists();

                    if (! $hasCollision) {
                        $assignedProviderId = $provider->id;
                        break;
                    }
                }

                if (! $assignedProviderId) {
                    throw new SlotAlreadyBookedException('All providers are currently booked for this time slot.');
                }

                $providerId = $assignedProviderId;
            } else {
                // Provider was explicitly chosen: Acquire pessimistic lock and check collision
                $collision = Appointment::where('branch_id', $branchId)
                    ->where('provider_id', $providerId)
                    ->whereDate('appointment_date', $appointmentDate)
                    ->whereNotIn('status', [Appointment::STATUS_CANCELLED, Appointment::STATUS_NO_SHOW])
                    ->where(function ($q) use ($startTime, $endTime) {
                        $q->where('start_time', '<', $endTime)
                            ->where('end_time', '>', $startTime);
                    })
                    ->lockForUpdate()
                    ->exists();

                if ($collision) {
                    throw new SlotAlreadyBookedException('This time slot is already booked for the selected specialist.');
                }
            }

            // Backend validation: Verify Provider is not on approved leave
            $onLeave = ProviderLeave::where('provider_id', $providerId)
                ->whereDate('start_date', '<=', $appointmentDate)
                ->whereDate('end_date', '>=', $appointmentDate)
                ->where('status', 'approved')
                ->where('is_full_day', true)
                ->exists();

            if ($onLeave) {
                throw new SlotAlreadyBookedException('The selected provider is on leave on this date.');
            }

            // Generate deterministic unique Reference Code
            $referenceCode = 'APT-'.str_replace('-', '', $appointmentDate).'-'.strtoupper(Str::random(6));
            while (Appointment::where('reference_code', $referenceCode)->exists()) {
                $referenceCode = 'APT-'.str_replace('-', '', $appointmentDate).'-'.strtoupper(Str::random(6));
            }

            // Create Appointment
            $appointment = Appointment::create([
                'reference_code' => $referenceCode,
                'branch_id' => $branchId,
                'service_id' => $serviceId,
                'provider_id' => $providerId,
                'customer_id' => $data['customer_id'] ?? ($actor?->isCustomer() ? $actor->id : null),
                'customer_name' => $data['customer_name'],
                'customer_email' => $data['customer_email'] ?? null,
                'customer_phone' => $data['customer_phone'],
                'appointment_date' => $appointmentDate,
                'start_time' => $startTime,
                'end_time' => $endTime,
                'duration_minutes' => $durationMinutes,
                'status' => Appointment::STATUS_CONFIRMED,
                'booking_source' => $data['booking_source'] ?? 'online',
                'notes' => $data['notes'] ?? null,
            ]);

            // Create Status Audit Record
            AppointmentStatusHistory::create([
                'appointment_id' => $appointment->id,
                'from_status' => null,
                'to_status' => Appointment::STATUS_CONFIRMED,
                'changed_by_user_id' => $actor?->id,
                'reason' => 'Initial appointment booking confirmed.',
            ]);

            // Dispatch confirmation notification
            if ($appointment->customer) {
                try {
                    $appointment->customer->notify(new AppointmentConfirmedNotification($appointment));
                } catch (\Throwable $e) {
                }
            }

            return $appointment->load(['branch', 'service', 'provider.user']);
        });
    }

    /**
     * Cancel an existing appointment with reason and state audit.
     */
    public function cancelAppointment(Appointment $appointment, string $reason, ?User $actor = null): Appointment
    {
        if (! $appointment->canBeCancelled()) {
            throw new InvalidArgumentException("Appointment with status '{$appointment->status}' cannot be cancelled.");
        }

        return DB::transaction(function () use ($appointment, $reason, $actor) {
            $fromStatus = $appointment->status;

            $appointment->update([
                'status' => Appointment::STATUS_CANCELLED,
                'cancellation_reason' => $reason,
                'cancelled_at' => now(),
            ]);

            // Audit history
            AppointmentStatusHistory::create([
                'appointment_id' => $appointment->id,
                'from_status' => $fromStatus,
                'to_status' => Appointment::STATUS_CANCELLED,
                'changed_by_user_id' => $actor?->id,
                'reason' => $reason,
            ]);

            // If there was an active queue token, cancel it
            if ($appointment->queueToken && $appointment->queueToken->status === QueueToken::STATUS_WAITING) {
                $appointment->queueToken->update([
                    'status' => QueueToken::STATUS_CANCELLED,
                ]);
            }

            if ($appointment->customer) {
                try {
                    $appointment->customer->notify(new AppointmentCancelledNotification($appointment, $reason));
                } catch (\Throwable $e) {
                }
            }

            return $appointment->fresh();
        });
    }

    /**
     * Reschedule appointment to a new date and time slot.
     *
     * @throws SlotAlreadyBookedException
     */
    public function rescheduleAppointment(
        Appointment $appointment,
        string $newDate,
        string $newStartTime,
        ?int $newProviderId = null,
        ?User $actor = null
    ): Appointment {
        if (! $appointment->canBeRescheduled()) {
            throw new InvalidArgumentException("Appointment with status '{$appointment->status}' cannot be rescheduled.");
        }

        $providerId = $newProviderId ?: $appointment->provider_id;
        $startTime = Carbon::parse($newStartTime)->format('H:i:s');
        $endTime = Carbon::parse($startTime)->addMinutes($appointment->duration_minutes)->format('H:i:s');

        return DB::transaction(function () use ($appointment, $newDate, $startTime, $endTime, $providerId, $actor) {
            // Check collision with lock
            $collision = Appointment::where('branch_id', $appointment->branch_id)
                ->where('provider_id', $providerId)
                ->whereDate('appointment_date', $newDate)
                ->where('id', '!=', $appointment->id)
                ->whereNotIn('status', [Appointment::STATUS_CANCELLED, Appointment::STATUS_NO_SHOW])
                ->where(function ($q) use ($startTime, $endTime) {
                    $q->where('start_time', '<', $endTime)
                        ->where('end_time', '>', $startTime);
                })
                ->lockForUpdate()
                ->exists();

            if ($collision) {
                throw new SlotAlreadyBookedException('The selected reschedule slot is already occupied.');
            }

            $fromStatus = $appointment->status;
            $oldDetails = "From: {$appointment->appointment_date->toDateString()} {$appointment->start_time} To: {$newDate} {$startTime}";

            $appointment->update([
                'appointment_date' => $newDate,
                'start_time' => $startTime,
                'end_time' => $endTime,
                'provider_id' => $providerId,
                'status' => Appointment::STATUS_RESCHEDULED,
            ]);

            // Immediately restore status to confirmed for the new date
            $appointment->update(['status' => Appointment::STATUS_CONFIRMED]);

            AppointmentStatusHistory::create([
                'appointment_id' => $appointment->id,
                'from_status' => $fromStatus,
                'to_status' => Appointment::STATUS_RESCHEDULED,
                'changed_by_user_id' => $actor?->id,
                'reason' => 'Appointment rescheduled. '.$oldDetails,
            ]);

            AppointmentStatusHistory::create([
                'appointment_id' => $appointment->id,
                'from_status' => Appointment::STATUS_RESCHEDULED,
                'to_status' => Appointment::STATUS_CONFIRMED,
                'changed_by_user_id' => $actor?->id,
                'reason' => 'Confirmed for new time slot.',
            ]);

            return $appointment->fresh(['branch', 'service', 'provider.user']);
        });
    }

    /**
     * Transition appointment status with strict validation and audit.
     */
    public function transitionStatus(Appointment $appointment, string $newStatus, ?string $reason = null, ?User $actor = null): Appointment
    {
        $validTransitions = [
            Appointment::STATUS_PENDING => [Appointment::STATUS_CONFIRMED, Appointment::STATUS_CANCELLED],
            Appointment::STATUS_CONFIRMED => [Appointment::STATUS_CHECKED_IN, Appointment::STATUS_CANCELLED, Appointment::STATUS_NO_SHOW, Appointment::STATUS_RESCHEDULED],
            Appointment::STATUS_CHECKED_IN => [Appointment::STATUS_WAITING, Appointment::STATUS_CANCELLED, Appointment::STATUS_NO_SHOW],
            Appointment::STATUS_WAITING => [Appointment::STATUS_SERVING, Appointment::STATUS_CANCELLED, Appointment::STATUS_NO_SHOW],
            Appointment::STATUS_SERVING => [Appointment::STATUS_COMPLETED, Appointment::STATUS_CANCELLED],
        ];

        $fromStatus = $appointment->status;

        if (isset($validTransitions[$fromStatus]) && ! in_array($newStatus, $validTransitions[$fromStatus])) {
            throw new InvalidArgumentException("Illegal status transition from '{$fromStatus}' to '{$newStatus}'.");
        }

        return DB::transaction(function () use ($appointment, $fromStatus, $newStatus, $reason, $actor) {
            $updateData = ['status' => $newStatus];

            if ($newStatus === Appointment::STATUS_CHECKED_IN) {
                $updateData['checked_in_at'] = now();
            }

            $appointment->update($updateData);

            AppointmentStatusHistory::create([
                'appointment_id' => $appointment->id,
                'from_status' => $fromStatus,
                'to_status' => $newStatus,
                'changed_by_user_id' => $actor?->id,
                'reason' => $reason ?? "Status changed from {$fromStatus} to {$newStatus}",
            ]);

            return $appointment->fresh();
        });
    }
}
