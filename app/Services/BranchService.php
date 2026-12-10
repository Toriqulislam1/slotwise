<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\BranchHoliday;
use App\Models\BranchSchedule;
use Illuminate\Support\Facades\DB;

class BranchService
{
    /**
     * Create a branch and initialize default weekly schedules.
     */
    public function createBranch(array $data): Branch
    {
        return DB::transaction(function () use ($data) {
            $branch = Branch::create([
                'name' => $data['name'],
                'code' => strtoupper($data['code']),
                'email' => $data['email'] ?? null,
                'phone' => $data['phone'] ?? null,
                'address' => $data['address'] ?? null,
                'city' => $data['city'] ?? null,
                'timezone' => $data['timezone'] ?? 'UTC',
                'slot_interval_minutes' => $data['slot_interval_minutes'] ?? 15,
                'is_active' => $data['is_active'] ?? true,
            ]);

            // Initialize default schedules (0 = Sunday to 6 = Saturday)
            for ($day = 0; $day <= 6; $day++) {
                BranchSchedule::create([
                    'branch_id' => $branch->id,
                    'day_of_week' => $day,
                    'open_time' => '09:00:00',
                    'close_time' => '18:00:00',
                    'is_closed' => ($day === 0), // Sunday closed by default
                ]);
            }

            return $branch;
        });
    }

    /**
     * Update branch details.
     */
    public function updateBranch(Branch $branch, array $data): Branch
    {
        $branch->update([
            'name' => $data['name'],
            'code' => strtoupper($data['code']),
            'email' => $data['email'] ?? null,
            'phone' => $data['phone'] ?? null,
            'address' => $data['address'] ?? null,
            'city' => $data['city'] ?? null,
            'timezone' => $data['timezone'] ?? $branch->timezone,
            'slot_interval_minutes' => $data['slot_interval_minutes'] ?? $branch->slot_interval_minutes,
            'is_active' => isset($data['is_active']) ? (bool) $data['is_active'] : $branch->is_active,
        ]);

        return $branch->fresh();
    }

    /**
     * Update weekly operating schedules for a branch.
     * Expects array format: [day_of_week => ['open_time' => '09:00', 'close_time' => '18:00', 'is_closed' => bool]]
     */
    public function updateWeeklySchedule(Branch $branch, array $days): void
    {
        DB::transaction(function () use ($branch, $days) {
            foreach ($days as $dayOfWeek => $schedule) {
                BranchSchedule::updateOrCreate(
                    [
                        'branch_id' => $branch->id,
                        'day_of_week' => (int) $dayOfWeek,
                    ],
                    [
                        'open_time' => $schedule['open_time'] ?? '09:00:00',
                        'close_time' => $schedule['close_time'] ?? '18:00:00',
                        'is_closed' => ! empty($schedule['is_closed']),
                    ]
                );
            }
        });
    }

    /**
     * Add a scheduled holiday or facility closure.
     */
    public function addHoliday(Branch $branch, array $data): BranchHoliday
    {
        return BranchHoliday::create([
            'branch_id' => $branch->id,
            'title' => $data['title'],
            'start_date' => $data['start_date'],
            'end_date' => $data['end_date'] ?? $data['start_date'],
            'start_time' => $data['start_time'] ?? null,
            'end_time' => $data['end_time'] ?? null,
            'is_full_day' => ! empty($data['is_full_day']),
        ]);
    }

    /**
     * Remove a scheduled holiday.
     */
    public function deleteHoliday(BranchHoliday $holiday): void
    {
        $holiday->delete();
    }

    /**
     * Sync services attached to a branch with custom pricing and duration.
     */
    public function syncServices(Branch $branch, array $servicesWithPivot): void
    {
        $syncData = [];
        foreach ($servicesWithPivot as $serviceId => $pivot) {
            $syncData[$serviceId] = [
                'custom_price' => $pivot['custom_price'] ?? null,
                'custom_duration_minutes' => $pivot['custom_duration_minutes'] ?? null,
                'is_active' => $pivot['is_active'] ?? true,
            ];
        }

        $branch->services()->sync($syncData);
    }
}
