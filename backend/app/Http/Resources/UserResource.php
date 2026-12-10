<?php

namespace App\Http\Resources;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin User
 */
class UserResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $roles = $this->getRoleNames()->values()->all();

        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'avatar' => $this->avatar,
            'status' => $this->status,
            'branch_id' => $this->branch_id,
            'roles' => $roles,
            'primary_role' => $roles[0] ?? null,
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
            'provider' => $this->whenLoaded('serviceProvider', function (): ?array {
                if (! $this->serviceProvider) {
                    return null;
                }

                return [
                    'id' => $this->serviceProvider->id,
                    'specialization' => $this->serviceProvider->specialization,
                    'room_number' => $this->serviceProvider->room_number,
                    'is_active' => $this->serviceProvider->is_active,
                ];
            }),
        ];
    }
}
