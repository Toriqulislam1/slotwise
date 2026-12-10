<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\Branch;
use App\Models\QueueStatusHistory;
use App\Models\QueueToken;
use App\Models\Service;
use App\Models\User;
use App\Notifications\CustomerTurnNotification;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class QueueManagementService
{
    /**
     * Generate a queue token for an arriving walk-in customer.
     */
    public function generateTokenForWalkIn(
        int $branchId,
        int $serviceId,
        string $customerName,
        ?string $customerPhone = null,
        ?int $providerId = null,
        ?User $actor = null
    ): QueueToken {
        $branch = Branch::findOrFail($branchId);
        $service = Service::findOrFail($serviceId);
        $today = Carbon::now($branch->timezone)->toDateString();

        return DB::transaction(function () use (
            $branchId,
            $serviceId,
            $service,
            $today,
            $customerName,
            $customerPhone,
            $providerId,
            $actor
        ) {
            // Check for duplicate active waiting entry for same phone & service today
            if ($customerPhone) {
                $duplicate = QueueToken::where('branch_id', $branchId)
                    ->where('service_id', $serviceId)
                    ->whereDate('token_date', $today)
                    ->where('customer_phone', $customerPhone)
                    ->whereIn('status', [QueueToken::STATUS_WAITING, QueueToken::STATUS_SERVING])
                    ->lockForUpdate()
                    ->first();

                if ($duplicate) {
                    return $duplicate;
                }
            }

            // Lock and increment daily sequence for this branch & service
            $maxSeq = QueueToken::where('branch_id', $branchId)
                ->whereDate('token_date', $today)
                ->where('service_id', $serviceId)
                ->lockForUpdate()
                ->max('daily_sequence') ?? 0;

            $sequence = $maxSeq + 1;
            $tokenPrefix = $service->token_prefix ?: 'A';
            $tokenNumber = $tokenPrefix.str_pad((string) $sequence, 3, '0', STR_PAD_LEFT);

            $token = QueueToken::create([
                'token_number' => $tokenNumber,
                'daily_sequence' => $sequence,
                'token_date' => $today,
                'branch_id' => $branchId,
                'service_id' => $serviceId,
                'provider_id' => $providerId,
                'appointment_id' => null,
                'customer_id' => null,
                'customer_name' => $customerName,
                'customer_phone' => $customerPhone,
                'priority' => QueueToken::PRIORITY_NORMAL,
                'status' => QueueToken::STATUS_WAITING,
            ]);

            QueueStatusHistory::create([
                'queue_token_id' => $token->id,
                'from_status' => null,
                'to_status' => QueueToken::STATUS_WAITING,
                'changed_by_user_id' => $actor?->id,
                'note' => 'Walk-in queue token issued.',
            ]);

            return $token->fresh(['branch', 'service']);
        });
    }

    /**
     * Check in a pre-booked appointment and issue a high-priority queue token.
     */
    public function generateTokenForAppointment(Appointment $appointment, ?User $actor = null): QueueToken
    {
        if ($appointment->status === Appointment::STATUS_CANCELLED) {
            throw new InvalidArgumentException('Cannot issue queue token for a cancelled appointment.');
        }

        return DB::transaction(function () use ($appointment, $actor) {
            // If already checked in and token exists, return it
            if ($appointment->queueToken) {
                return $appointment->queueToken;
            }

            $branch = $appointment->branch;
            $service = $appointment->service;
            $today = Carbon::now($branch->timezone)->toDateString();

            // Lock daily sequence
            $maxSeq = QueueToken::where('branch_id', $appointment->branch_id)
                ->whereDate('token_date', $today)
                ->where('service_id', $appointment->service_id)
                ->lockForUpdate()
                ->max('daily_sequence') ?? 0;

            $sequence = $maxSeq + 1;
            $tokenPrefix = $service->token_prefix ?: 'A';
            $tokenNumber = $tokenPrefix.str_pad((string) $sequence, 3, '0', STR_PAD_LEFT);

            $token = QueueToken::create([
                'token_number' => $tokenNumber,
                'daily_sequence' => $sequence,
                'token_date' => $today,
                'branch_id' => $appointment->branch_id,
                'service_id' => $appointment->service_id,
                'provider_id' => $appointment->provider_id,
                'appointment_id' => $appointment->id,
                'customer_id' => $appointment->customer_id,
                'customer_name' => $appointment->customer_name,
                'customer_phone' => $appointment->customer_phone,
                'priority' => QueueToken::PRIORITY_HIGH, // Booked appointments have higher priority
                'status' => QueueToken::STATUS_WAITING,
            ]);

            // Transition appointment to checked_in / waiting
            $appointment->update([
                'status' => Appointment::STATUS_CHECKED_IN,
                'checked_in_at' => now(),
            ]);

            QueueStatusHistory::create([
                'queue_token_id' => $token->id,
                'from_status' => null,
                'to_status' => QueueToken::STATUS_WAITING,
                'changed_by_user_id' => $actor?->id,
                'note' => "Checked in for appointment [{$appointment->reference_code}].",
            ]);

            return $token->fresh(['branch', 'service', 'appointment']);
        });
    }

    /**
     * Call the next available customer in queue to a designated counter or room.
     *
     * @param  array<int, int>|null  $serviceIds
     */
    public function callNext(
        int $branchId,
        string $counterNumber,
        ?int $serviceId = null,
        ?int $providerId = null,
        ?User $actor = null,
        ?array $serviceIds = null,
    ): ?QueueToken {
        $branch = Branch::findOrFail($branchId);
        $today = Carbon::now($branch->timezone)->toDateString();

        return DB::transaction(function () use (
            $branchId,
            $today,
            $counterNumber,
            $serviceId,
            $providerId,
            $actor,
            $serviceIds,
        ) {
            // 1. Auto-complete any existing token currently serving at this counter
            $currentServing = QueueToken::where('branch_id', $branchId)
                ->whereDate('token_date', $today)
                ->where('counter_number', $counterNumber)
                ->where('status', QueueToken::STATUS_SERVING)
                ->lockForUpdate()
                ->first();

            if ($currentServing) {
                $this->completeToken($currentServing, $actor);
            }

            // 2. Query next waiting token by priority and queue arrival order
            $query = QueueToken::where('branch_id', $branchId)
                ->whereDate('token_date', $today)
                ->where('status', QueueToken::STATUS_WAITING);

            if ($serviceId) {
                $query->where('service_id', $serviceId);
            } elseif ($serviceIds !== null && $serviceIds !== []) {
                $query->whereIn('service_id', $serviceIds);
            }

            if ($providerId) {
                $query->where(function ($q) use ($providerId) {
                    $q->where('provider_id', $providerId)
                        ->orWhereNull('provider_id');
                });
            }

            $nextToken = $query->orderBy('priority', 'asc')
                ->orderBy('daily_sequence', 'asc')
                ->lockForUpdate()
                ->first();

            if (! $nextToken) {
                return null;
            }

            $now = now();
            $waitTime = (int) $nextToken->created_at->diffInMinutes($now);

            $nextToken->update([
                'status' => QueueToken::STATUS_SERVING,
                'counter_number' => $counterNumber,
                'called_at' => $now,
                'serving_start_at' => $now,
                'wait_time_minutes' => $waitTime,
            ]);

            // Sync appointment status if linked
            if ($nextToken->appointment) {
                $nextToken->appointment->update(['status' => Appointment::STATUS_SERVING]);
            }

            QueueStatusHistory::create([
                'queue_token_id' => $nextToken->id,
                'from_status' => QueueToken::STATUS_WAITING,
                'to_status' => QueueToken::STATUS_SERVING,
                'counter_number' => $counterNumber,
                'changed_by_user_id' => $actor?->id,
                'note' => "Called to {$counterNumber} after {$waitTime} min wait.",
            ]);

            if ($nextToken->customer) {
                try {
                    $nextToken->customer->notify(new CustomerTurnNotification($nextToken));
                } catch (\Throwable $e) {
                }
            }

            return $nextToken->fresh(['branch', 'service', 'appointment']);
        });
    }

    /**
     * Recall a currently serving or skipped customer.
     */
    public function recallToken(QueueToken $token, ?User $actor = null): QueueToken
    {
        return DB::transaction(function () use ($token, $actor) {
            $token->increment('recall_count');
            $token->update(['called_at' => now()]);

            QueueStatusHistory::create([
                'queue_token_id' => $token->id,
                'from_status' => $token->status,
                'to_status' => $token->status,
                'counter_number' => $token->counter_number,
                'changed_by_user_id' => $actor?->id,
                'note' => "Customer recalled (Attempt #{$token->recall_count}).",
            ]);

            return $token->fresh();
        });
    }

    /**
     * Skip an absent customer.
     */
    public function skipToken(QueueToken $token, ?string $reason = null, ?User $actor = null): QueueToken
    {
        return DB::transaction(function () use ($token, $reason, $actor) {
            $fromStatus = $token->status;

            $token->update([
                'status' => QueueToken::STATUS_SKIPPED,
            ]);

            if ($token->appointment) {
                $token->appointment->update(['status' => Appointment::STATUS_NO_SHOW]);
            }

            QueueStatusHistory::create([
                'queue_token_id' => $token->id,
                'from_status' => $fromStatus,
                'to_status' => QueueToken::STATUS_SKIPPED,
                'counter_number' => $token->counter_number,
                'changed_by_user_id' => $actor?->id,
                'note' => $reason ?? 'Customer absent on call.',
            ]);

            return $token->fresh();
        });
    }

    /**
     * Mark a customer session as completed.
     */
    public function completeToken(QueueToken $token, ?User $actor = null): QueueToken
    {
        return DB::transaction(function () use ($token, $actor) {
            $fromStatus = $token->status;
            $now = now();
            $serviceTime = $token->serving_start_at ? (int) $token->serving_start_at->diffInMinutes($now) : 0;

            $token->update([
                'status' => QueueToken::STATUS_COMPLETED,
                'serving_end_at' => $now,
                'service_time_minutes' => $serviceTime,
            ]);

            if ($token->appointment) {
                $token->appointment->update(['status' => Appointment::STATUS_COMPLETED]);
            }

            QueueStatusHistory::create([
                'queue_token_id' => $token->id,
                'from_status' => $fromStatus,
                'to_status' => QueueToken::STATUS_COMPLETED,
                'counter_number' => $token->counter_number,
                'changed_by_user_id' => $actor?->id,
                'note' => "Completed in {$serviceTime} minutes.",
            ]);

            return $token->fresh();
        });
    }

    /**
     * Transfer customer to another service queue while preserving priority.
     */
    public function transferToken(QueueToken $token, int $newServiceId, ?User $actor = null): QueueToken
    {
        $newService = Service::findOrFail($newServiceId);

        return DB::transaction(function () use ($token, $newServiceId, $newService, $actor) {
            $fromService = $token->service->name ?? 'Unknown';

            $token->update([
                'service_id' => $newServiceId,
                'counter_number' => null,
                'status' => QueueToken::STATUS_WAITING,
                'called_at' => null,
                'serving_start_at' => null,
            ]);

            QueueStatusHistory::create([
                'queue_token_id' => $token->id,
                'from_status' => QueueToken::STATUS_SERVING,
                'to_status' => QueueToken::STATUS_WAITING,
                'changed_by_user_id' => $actor?->id,
                'note' => "Transferred from {$fromService} to {$newService->name}.",
            ]);

            return $token->fresh(['branch', 'service']);
        });
    }

    /**
     * Get real-time queue snapshot for public monitors, reception desk, or provider dashboards.
     */
    public function getLiveQueueSnapshot(int $branchId): array
    {
        $branch = Branch::findOrFail($branchId);
        $today = Carbon::now($branch->timezone)->toDateString();

        $serving = QueueToken::with(['service', 'provider.user'])
            ->where('branch_id', $branchId)
            ->whereDate('token_date', $today)
            ->where('status', QueueToken::STATUS_SERVING)
            ->orderBy('called_at', 'desc')
            ->get();

        $waiting = QueueToken::with(['service'])
            ->where('branch_id', $branchId)
            ->whereDate('token_date', $today)
            ->where('status', QueueToken::STATUS_WAITING)
            ->orderBy('priority', 'asc')
            ->orderBy('daily_sequence', 'asc')
            ->get();

        $completedCount = QueueToken::where('branch_id', $branchId)
            ->whereDate('token_date', $today)
            ->where('status', QueueToken::STATUS_COMPLETED)
            ->count();

        $avgWaitTime = (int) QueueToken::where('branch_id', $branchId)
            ->whereDate('token_date', $today)
            ->whereNotNull('wait_time_minutes')
            ->avg('wait_time_minutes');

        return [
            'branch_id' => $branchId,
            'branch_name' => $branch->name,
            'date' => $today,
            'serving' => $serving,
            'waiting' => $waiting,
            'waiting_count' => $waiting->count(),
            'serving_count' => $serving->count(),
            'completed_count' => $completedCount,
            'average_wait_time_minutes' => $avgWaitTime,
        ];
    }
}
