<?php

namespace App\Http\Resources;

use App\Models\Appointment;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Appointment
 */
class AppointmentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $formattedStart = $this->start_time ? Carbon::parse($this->start_time)->format('h:i A') : null;
        $formattedEnd = $this->end_time ? Carbon::parse($this->end_time)->format('h:i A') : null;

        return [
            'id' => $this->id,
            'reference_code' => $this->reference_code,
            'branch_id' => $this->branch_id,
            'service_id' => $this->service_id,
            'provider_id' => $this->provider_id,
            'customer_name' => $this->customer_name,
            'customer_email' => $this->customer_email,
            'customer_phone' => $this->customer_phone,
            'appointment_date' => $this->appointment_date?->toDateString(),
            'formatted_date' => $this->appointment_date?->format('D, M d, Y'),
            'start_time' => $this->start_time,
            'end_time' => $this->end_time,
            'formatted_start' => $formattedStart,
            'formatted_end' => $formattedEnd,
            'duration_minutes' => $this->duration_minutes,
            'status' => $this->status,
            'booking_source' => $this->booking_source,
            'notes' => $this->notes,
            'cancellation_reason' => $this->cancellation_reason,
            'can_be_cancelled' => $this->canBeCancelled(),
            'can_be_checked_in' => $this->canBeCheckedIn() && ! $this->queueToken,
            'branch' => $this->whenLoaded('branch', function (): ?array {
                if (! $this->branch) {
                    return null;
                }

                return [
                    'id' => $this->branch->id,
                    'name' => $this->branch->name,
                    'code' => $this->branch->code,
                    'city' => $this->branch->city,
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
                    'price' => (float) $this->service->price,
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
            'queue_token' => $this->whenLoaded('queueToken', function (): ?array {
                if (! $this->queueToken) {
                    return null;
                }

                return [
                    'id' => $this->queueToken->id,
                    'token_number' => $this->queueToken->token_number,
                    'status' => $this->queueToken->status,
                    'counter_number' => $this->queueToken->counter_number,
                ];
            }),
        ];
    }
}
