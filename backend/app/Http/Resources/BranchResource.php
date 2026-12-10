<?php

namespace App\Http\Resources;

use App\Models\Branch;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Branch
 */
class BranchResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'code' => $this->code,
            'email' => $this->email,
            'phone' => $this->phone,
            'address' => $this->address,
            'city' => $this->city,
            'timezone' => $this->timezone,
            'slot_interval_minutes' => $this->slot_interval_minutes,
            'is_active' => $this->is_active,
            'service_ids' => $this->whenLoaded(
                'services',
                fn (): array => $this->services->pluck('id')->values()->all(),
            ),
        ];
    }
}
