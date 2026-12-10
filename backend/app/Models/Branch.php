<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Branch extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name',
        'code',
        'email',
        'phone',
        'address',
        'city',
        'timezone',
        'slot_interval_minutes',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'slot_interval_minutes' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function services(): BelongsToMany
    {
        return $this->belongsToMany(Service::class, 'branch_service')
            ->withPivot('custom_price', 'custom_duration_minutes', 'is_active')
            ->withTimestamps();
    }

    public function providers(): BelongsToMany
    {
        return $this->belongsToMany(ServiceProvider::class, 'branch_provider', 'branch_id', 'provider_id')
            ->withPivot('is_primary')
            ->withTimestamps();
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(BranchSchedule::class);
    }

    public function holidays(): HasMany
    {
        return $this->hasMany(BranchHoliday::class);
    }

    public function appointments(): HasMany
    {
        return $this->hasMany(Appointment::class);
    }

    public function queueTokens(): HasMany
    {
        return $this->hasMany(QueueToken::class);
    }

    public function staff(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
}
