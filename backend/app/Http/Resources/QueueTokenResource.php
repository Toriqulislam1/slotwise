<?php

namespace App\Http\Resources;

use App\Models\QueueToken;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin QueueToken
 */
class QueueTokenResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $priorityLabel = match ($this->priority) {
            QueueToken::PRIORITY_HIGH => 'Booked',
            QueueToken::PRIORITY_EMERGENCY => 'Emergency',
            default => 'Walk-In',
        };

        $waitMinutesElapsed = $this->status === QueueToken::STATUS_WAITING && $this->created_at
            ? (int) $this->created_at->diffInMinutes(now())
            : ($this->wait_time_minutes ?? 0);

        return [
            'id' => $this->id,
            'token_number' => $this->token_number,
            'daily_sequence' => $this->daily_sequence,
            'token_date' => $this->token_date?->toDateString(),
            'branch_id' => $this->branch_id,
            'service_id' => $this->service_id,
            'provider_id' => $this->provider_id,
            'appointment_id' => $this->appointment_id,
            'customer_name' => $this->customer_name,
            'priority' => $this->priority,
            'priority_label' => $priorityLabel,
            'counter_number' => $this->counter_number,
            'status' => $this->status,
            'wait_time_minutes' => $this->wait_time_minutes,
            'wait_minutes_elapsed' => $waitMinutesElapsed,
            'service_time_minutes' => $this->service_time_minutes,
            'recall_count' => $this->recall_count ?? 0,
            'called_at' => $this->called_at?->toIso8601String(),
            'called_time' => $this->called_at?->format('h:i A'),
            'serving_start_time' => $this->serving_start_at?->format('h:i A'),
            'created_at' => $this->created_at?->toIso8601String(),
            'branch' => $this->whenLoaded('branch', function (): ?array {
                if (! $this->branch) {
                    return null;
                }

                return [
                    'id' => $this->branch->id,
                    'name' => $this->branch->name,
                    'code' => $this->branch->code,
                    'timezone' => $this->branch->timezone,
                ];
            }),
            'service' => $this->whenLoaded('service', function (): ?array {
                if (! $this->service) {
                    return null;
                }

                return [
                    'id' => $this->service->id,
                    'name' => $this->service->name,
                    'duration_minutes' => $this->service->duration_minutes,
                    'token_prefix' => $this->service->token_prefix,
                ];
            }),
            'provider' => $this->whenLoaded('provider', function (): ?array {
                if (! $this->provider) {
                    return null;
                }

                return [
                    'id' => $this->provider->id,
                    'name' => $this->provider->name,
                    'room_number' => $this->provider->room_number,
                    'specialization' => $this->provider->specialization,
                ];
            }),
            'appointment' => $this->whenLoaded('appointment', function (): ?array {
                if (! $this->appointment) {
                    return null;
                }

                return [
                    'id' => $this->appointment->id,
                    'reference_code' => $this->appointment->reference_code,
                    'notes' => $this->appointment->notes,
                ];
            }),
        ];
    }
}
