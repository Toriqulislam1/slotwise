<?php

namespace App\Services;

use App\Models\Service;
use Illuminate\Support\Str;

class CatalogService
{
    /**
     * Create a new service.
     */
    public function createService(array $data): Service
    {
        $slug = Str::slug($data['name']);
        $originalSlug = $slug;
        $counter = 1;
        while (Service::where('slug', $slug)->exists()) {
            $slug = "{$originalSlug}-{$counter}";
            $counter++;
        }

        return Service::create([
            'name' => $data['name'],
            'slug' => $slug,
            'description' => $data['description'] ?? null,
            'duration_minutes' => (int) ($data['duration_minutes'] ?? 15),
            'buffer_before_minutes' => (int) ($data['buffer_before_minutes'] ?? 0),
            'buffer_after_minutes' => (int) ($data['buffer_after_minutes'] ?? 0),
            'price' => (float) ($data['price'] ?? 0.00),
            'token_prefix' => strtoupper($data['token_prefix'] ?? 'A'),
            'is_active' => isset($data['is_active']) ? (bool) $data['is_active'] : true,
        ]);
    }

    /**
     * Update an existing service.
     */
    public function updateService(Service $service, array $data): Service
    {
        $service->update([
            'name' => $data['name'],
            'description' => $data['description'] ?? null,
            'duration_minutes' => (int) ($data['duration_minutes'] ?? $service->duration_minutes),
            'buffer_before_minutes' => (int) ($data['buffer_before_minutes'] ?? $service->buffer_before_minutes),
            'buffer_after_minutes' => (int) ($data['buffer_after_minutes'] ?? $service->buffer_after_minutes),
            'price' => (float) ($data['price'] ?? $service->price),
            'token_prefix' => strtoupper($data['token_prefix'] ?? $service->token_prefix),
            'is_active' => isset($data['is_active']) ? (bool) $data['is_active'] : $service->is_active,
        ]);

        return $service->fresh();
    }

    /**
     * Assign providers to a service.
     */
    public function assignProviders(Service $service, array $providerIds): void
    {
        $service->providers()->sync($providerIds);
    }

    /**
     * Toggle service active status.
     */
    public function toggleStatus(Service $service): bool
    {
        $service->is_active = ! $service->is_active;
        $service->save();

        return $service->is_active;
    }
}
