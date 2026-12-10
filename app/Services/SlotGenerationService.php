<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\Branch;
use App\Models\BranchHoliday;
use App\Models\BranchSchedule;
use App\Models\ProviderLeave;
use App\Models\ProviderSchedule;
use App\Models\Service;
use App\Models\ServiceProvider;
use App\Models\Setting;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class SlotGenerationService
{
    /**
     * Dynamically compute available appointment slots.
     *
     * @param int $branchId
     * @param int $serviceId
     * @param string $date (Y-m-d)
     * @param int|null $providerId
     * @return array
     */
    public function getAvailableSlots(int $branchId, int $serviceId, string $date, ?int $providerId = null): array
    {
        $branch = Branch::with('schedules')->find($branchId);
        if (! $branch || ! $branch->is_active) {
            return [
                'success' => false,
                'message' => 'Branch not found or inactive.',
                'slots' => [],
            ];
        }

        $service = Service::find($serviceId);
        if (! $service || ! $service->is_active) {
            return [
                'success' => false,
                'message' => 'Service not found or inactive.',
                'slots' => [],
            ];
        }

        $targetDate = Carbon::parse($date, $branch->timezone);
        $dayOfWeek = $targetDate->dayOfWeek; // 0=Sunday, 6=Saturday

        // 1. Check Full-Day Branch Holiday
        $isHoliday = BranchHoliday::where('branch_id', $branchId)
            ->whereDate('start_date', '<=', $date)
            ->whereDate('end_date', '>=', $date)
            ->where('is_full_day', true)
            ->exists();

        if ($isHoliday) {
            return [
                'success' => true,
                'message' => 'The selected branch is closed on this date for a scheduled holiday.',
                'branch_name' => $branch->name,
                'service_name' => $service->name,
                'date' => $date,
                'slots' => [],
            ];
        }

        // 2. Check Partial Branch Holidays
        $partialHolidays = BranchHoliday::where('branch_id', $branchId)
            ->whereDate('start_date', '<=', $date)
            ->whereDate('end_date', '>=', $date)
            ->where('is_full_day', false)
            ->get();

        // 3. Check Branch Operating Hours for this Day of Week
        $branchSchedule = BranchSchedule::where('branch_id', $branchId)
            ->where('day_of_week', $dayOfWeek)
            ->first();

        if (! $branchSchedule || $branchSchedule->is_closed) {
            return [
                'success' => true,
                'message' => 'The facility is closed on ' . $targetDate->format('l') . 's.',
                'branch_name' => $branch->name,
                'service_name' => $service->name,
                'date' => $date,
                'slots' => [],
            ];
        }

        $branchOpen = Carbon::parse($date . ' ' . $branchSchedule->open_time, $branch->timezone);
        $branchClose = Carbon::parse($date . ' ' . $branchSchedule->close_time, $branch->timezone);

        // 4. Resolve Eligible Service Providers
        $providersQuery = ServiceProvider::with('user')
            ->where('is_active', true)
            ->whereHas('branches', function ($q) use ($branchId) {
                $q->where('branch_id', $branchId);
            })
            ->whereHas('services', function ($q) use ($serviceId) {
                $q->where('service_id', $serviceId);
            });

        if ($providerId) {
            $providersQuery->where('id', $providerId);
        }

        $eligibleProviders = $providersQuery->get();
        if ($eligibleProviders->isEmpty()) {
            return [
                'success' => true,
                'message' => 'No active service providers available for this service at the selected branch.',
                'branch_name' => $branch->name,
                'service_name' => $service->name,
                'date' => $date,
                'slots' => [],
            ];
        }

        // 5. Calculate Slot Step & Duration
        $durationMinutes = $service->duration_minutes;
        $bufferBefore = $service->buffer_before_minutes;
        $bufferAfter = $service->buffer_after_minutes;
        $gridInterval = $branch->slot_interval_minutes > 0 ? $branch->slot_interval_minutes : $durationMinutes;

        $leadTimeMinutes = (int) Setting::get('booking_lead_time_minutes', 15);
        $currentBranchTime = Carbon::now($branch->timezone);

        // Preload existing bookings for eligible providers on this date
        $providerIds = $eligibleProviders->pluck('id')->toArray();
        $existingAppointments = Appointment::where('branch_id', $branchId)
            ->whereIn('provider_id', $providerIds)
            ->whereDate('appointment_date', $date)
            ->whereNotIn('status', [Appointment::STATUS_CANCELLED, Appointment::STATUS_NO_SHOW])
            ->get()
            ->groupBy('provider_id');

        // Preload provider schedules and leaves
        $providerSchedules = ProviderSchedule::whereIn('provider_id', $providerIds)
            ->where('branch_id', $branchId)
            ->where('day_of_week', $dayOfWeek)
            ->where('is_available', true)
            ->get()
            ->keyBy('provider_id');

        $providerLeaves = ProviderLeave::whereIn('provider_id', $providerIds)
            ->whereDate('start_date', '<=', $date)
            ->whereDate('end_date', '>=', $date)
            ->where('status', 'approved')
            ->get()
            ->groupBy('provider_id');

        // 6. Generate Discrete Slots and Check Availability for Each Provider
        $slotsMap = [];

        foreach ($eligibleProviders as $provider) {
            $pId = $provider->id;

            // Check if provider on full-day leave
            $leaves = $providerLeaves->get($pId, collect());
            if ($leaves->where('is_full_day', true)->isNotEmpty()) {
                continue; // Provider is completely on leave
            }

            // Check provider schedule
            $pSchedule = $providerSchedules->get($pId);
            if (! $pSchedule) {
                continue; // Provider does not work on this day at this branch
            }

            $providerStart = Carbon::parse($date . ' ' . $pSchedule->start_time, $branch->timezone);
            $providerEnd = Carbon::parse($date . ' ' . $pSchedule->end_time, $branch->timezone);

            // Shift is bounded by branch operating hours
            $effectiveStart = $providerStart->greaterThan($branchOpen) ? $providerStart->copy() : $branchOpen->copy();
            $effectiveEnd = $providerEnd->lessThan($branchClose) ? $providerEnd->copy() : $branchClose->copy();

            if ($effectiveStart->greaterThanOrEqualTo($effectiveEnd)) {
                continue;
            }

            // Provider break times
            $hasBreak = ! empty($pSchedule->break_start_time) && ! empty($pSchedule->break_end_time);
            $breakStart = $hasBreak ? Carbon::parse($date . ' ' . $pSchedule->break_start_time, $branch->timezone) : null;
            $breakEnd = $hasBreak ? Carbon::parse($date . ' ' . $pSchedule->break_end_time, $branch->timezone) : null;

            // Provider bookings
            $pAppointments = $existingAppointments->get($pId, collect());

            // Iterate along the grid
            $cursor = $effectiveStart->copy();
            while ($cursor->copy()->addMinutes($durationMinutes)->lessThanOrEqualTo($effectiveEnd)) {
                $slotStart = $cursor->copy();
                $slotEnd = $slotStart->copy()->addMinutes($durationMinutes);
                $bufferedEnd = $slotEnd->copy()->addMinutes($bufferAfter);

                $timeKey = $slotStart->format('H:i:s');
                $isSlotAvailable = true;
                $unavailableReason = null;

                // A. Past Time Check (if date is today)
                if ($targetDate->isToday()) {
                    $cutoffTime = $currentBranchTime->copy()->addMinutes($leadTimeMinutes);
                    if ($slotStart->lessThan($cutoffTime)) {
                        $isSlotAvailable = false;
                        $unavailableReason = 'Past time or inside lead-time window.';
                    }
                }

                // B. Provider Break Check
                if ($isSlotAvailable && $hasBreak) {
                    // Check intersection: slotStart < breakEnd && slotEnd > breakStart
                    if ($slotStart->lessThan($breakEnd) && $slotEnd->greaterThan($breakStart)) {
                        $isSlotAvailable = false;
                        $unavailableReason = 'Provider scheduled break.';
                    }
                }

                // C. Partial Holiday Check
                if ($isSlotAvailable && $partialHolidays->isNotEmpty()) {
                    foreach ($partialHolidays as $holiday) {
                        if ($holiday->start_time && $holiday->end_time) {
                            $holStart = Carbon::parse($date . ' ' . $holiday->start_time, $branch->timezone);
                            $holEnd = Carbon::parse($date . ' ' . $holiday->end_time, $branch->timezone);
                            if ($slotStart->lessThan($holEnd) && $slotEnd->greaterThan($holStart)) {
                                $isSlotAvailable = false;
                                $unavailableReason = 'Branch partial closure.';
                                break;
                            }
                        }
                    }
                }

                // D. Partial Provider Leave Check
                if ($isSlotAvailable && $leaves->isNotEmpty()) {
                    foreach ($leaves as $leave) {
                        if (! $leave->is_full_day && $leave->start_time && $leave->end_time) {
                            $lStart = Carbon::parse($date . ' ' . $leave->start_time, $branch->timezone);
                            $lEnd = Carbon::parse($date . ' ' . $leave->end_time, $branch->timezone);
                            if ($slotStart->lessThan($lEnd) && $slotEnd->greaterThan($lStart)) {
                                $isSlotAvailable = false;
                                $unavailableReason = 'Provider on partial leave.';
                                break;
                            }
                        }
                    }
                }

                // E. Existing Appointments Overlap Check
                if ($isSlotAvailable && $pAppointments->isNotEmpty()) {
                    foreach ($pAppointments as $apt) {
                        $aptStart = Carbon::parse($date . ' ' . $apt->start_time, $branch->timezone);
                        $aptEnd = Carbon::parse($date . ' ' . $apt->end_time, $branch->timezone);

                        // Overlap condition:
                        // Slot Start < Apt End AND Slot Buffered End > Apt Start
                        if ($slotStart->lessThan($aptEnd) && $bufferedEnd->greaterThan($aptStart)) {
                            $isSlotAvailable = false;
                            $unavailableReason = 'Already booked.';
                            break;
                        }
                    }
                }

                // Initialize slot entry in map if not present
                if (! isset($slotsMap[$timeKey])) {
                    $slotsMap[$timeKey] = [
                        'start_time' => $slotStart->format('H:i'),
                        'end_time' => $slotEnd->format('H:i'),
                        'formatted_start' => $slotStart->format('h:i A'),
                        'formatted_end' => $slotEnd->format('h:i A'),
                        'available' => false,
                        'available_providers' => [],
                        'all_providers_count' => 0,
                    ];
                }

                $slotsMap[$timeKey]['all_providers_count']++;

                if ($isSlotAvailable) {
                    $slotsMap[$timeKey]['available'] = true;
                    $slotsMap[$timeKey]['available_providers'][] = [
                        'id' => $provider->id,
                        'name' => $provider->user ? $provider->user->name : 'Specialist',
                        'room' => $provider->room_number,
                        'specialization' => $provider->specialization,
                    ];
                }

                // Advance cursor by grid step
                $cursor->addMinutes($gridInterval);
            }
        }

        // Sort slots by time
        ksort($slotsMap);
        $finalSlots = array_values($slotsMap);

        return [
            'success' => true,
            'branch_id' => $branchId,
            'branch_name' => $branch->name,
            'service_id' => $serviceId,
            'service_name' => $service->name,
            'duration_minutes' => $durationMinutes,
            'date' => $date,
            'day_name' => $targetDate->format('l'),
            'total_slots' => count($finalSlots),
            'available_slots_count' => count(array_filter($finalSlots, fn ($s) => $s['available'])),
            'slots' => $finalSlots,
        ];
    }
}
