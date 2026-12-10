<?php

namespace App\Services;

use App\Models\ProviderLeave;
use App\Models\ProviderSchedule;
use App\Models\ServiceProvider;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class ProviderManagementService
{
    /**
     * Create a service provider with their underlying User account.
     */
    public function createProvider(
        array $userData,
        array $providerData,
        array $branchIds = [],
        array $serviceIds = []
    ): ServiceProvider {
        return DB::transaction(function () use ($userData, $providerData, $branchIds, $serviceIds) {
            $user = User::create([
                'name' => $userData['name'],
                'email' => $userData['email'],
                'phone' => $userData['phone'] ?? null,
                'password' => Hash::make($userData['password'] ?? 'password123'),
                'status' => 'active',
                'branch_id' => $branchIds[0] ?? null,
            ]);

            $user->assignRole('Service Provider');

            $provider = ServiceProvider::create([
                'user_id' => $user->id,
                'specialization' => $providerData['specialization'],
                'license_number' => $providerData['license_number'] ?? null,
                'room_number' => $providerData['room_number'] ?? null,
                'bio' => $providerData['bio'] ?? null,
                'is_active' => $providerData['is_active'] ?? true,
            ]);

            if (! empty($branchIds)) {
                $branchSync = [];
                foreach ($branchIds as $idx => $bId) {
                    $branchSync[$bId] = ['is_primary' => ($idx === 0)];
                }
                $provider->branches()->sync($branchSync);
            }

            if (! empty($serviceIds)) {
                $provider->services()->sync($serviceIds);
            }

            // Create default schedule for primary branch (Monday to Saturday 09:00 - 17:00, lunch 13:00 - 14:00)
            if (! empty($branchIds)) {
                $primaryBranchId = $branchIds[0];
                for ($day = 1; $day <= 6; $day++) {
                    ProviderSchedule::create([
                        'provider_id' => $provider->id,
                        'branch_id' => $primaryBranchId,
                        'day_of_week' => $day,
                        'start_time' => '09:00:00',
                        'end_time' => '17:00:00',
                        'break_start_time' => '13:00:00',
                        'break_end_time' => '14:00:00',
                        'is_available' => true,
                    ]);
                }
            }

            return $provider->load(['user', 'branches', 'services']);
        });
    }

    /**
     * Update an existing provider profile and associations.
     */
    public function updateProvider(
        ServiceProvider $provider,
        array $userData,
        array $providerData,
        array $branchIds = [],
        array $serviceIds = []
    ): ServiceProvider {
        return DB::transaction(function () use ($provider, $userData, $providerData, $branchIds, $serviceIds) {
            $userUpdate = [
                'name' => $userData['name'],
                'phone' => $userData['phone'] ?? $provider->user->phone,
            ];

            if (! empty($userData['password'])) {
                $userUpdate['password'] = Hash::make($userData['password']);
            }

            $provider->user->update($userUpdate);

            $provider->update([
                'specialization' => $providerData['specialization'],
                'license_number' => $providerData['license_number'] ?? null,
                'room_number' => $providerData['room_number'] ?? null,
                'bio' => $providerData['bio'] ?? null,
                'is_active' => isset($providerData['is_active']) ? (bool) $providerData['is_active'] : $provider->is_active,
            ]);

            if (! empty($branchIds)) {
                $branchSync = [];
                foreach ($branchIds as $idx => $bId) {
                    $branchSync[$bId] = ['is_primary' => ($idx === 0)];
                }
                $provider->branches()->sync($branchSync);
            }

            if (! empty($serviceIds)) {
                $provider->services()->sync($serviceIds);
            }

            return $provider->fresh(['user', 'branches', 'services']);
        });
    }

    /**
     * Update weekly working shift roster for a provider at a specific branch.
     * Expects: [day_of_week => ['start_time' => '09:00', 'end_time' => '17:00', 'break_start_time' => '13:00', 'break_end_time' => '14:00', 'is_available' => bool]]
     */
    public function updateWeeklyRoster(ServiceProvider $provider, int $branchId, array $days): void
    {
        DB::transaction(function () use ($provider, $branchId, $days) {
            foreach ($days as $dayOfWeek => $schedule) {
                ProviderSchedule::updateOrCreate(
                    [
                        'provider_id' => $provider->id,
                        'branch_id' => $branchId,
                        'day_of_week' => (int) $dayOfWeek,
                    ],
                    [
                        'start_time' => $schedule['start_time'] ?? '09:00:00',
                        'end_time' => $schedule['end_time'] ?? '17:00:00',
                        'break_start_time' => $schedule['break_start_time'] ?? null,
                        'break_end_time' => $schedule['break_end_time'] ?? null,
                        'is_available' => ! empty($schedule['is_available']),
                    ]
                );
            }
        });
    }

    /**
     * Register a provider leave/vacation/sick period.
     */
    public function recordLeave(ServiceProvider $provider, array $data, ?int $approverId = null): ProviderLeave
    {
        return ProviderLeave::create([
            'provider_id' => $provider->id,
            'leave_type' => $data['leave_type'] ?? 'vacation',
            'start_date' => $data['start_date'],
            'end_date' => $data['end_date'] ?? $data['start_date'],
            'start_time' => $data['start_time'] ?? null,
            'end_time' => $data['end_time'] ?? null,
            'is_full_day' => ! empty($data['is_full_day']),
            'reason' => $data['reason'] ?? null,
            'status' => $data['status'] ?? 'approved',
            'approved_by' => $approverId,
        ]);
    }

    /**
     * Cancel an approved leave.
     */
    public function cancelLeave(ProviderLeave $leave): void
    {
        $leave->delete();
    }
}
