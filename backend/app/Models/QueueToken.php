<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class QueueToken extends Model
{
    use HasFactory;

    public const STATUS_WAITING = 'waiting';

    public const STATUS_SERVING = 'serving';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_SKIPPED = 'skipped';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_NO_SHOW = 'no_show';

    public const PRIORITY_HIGH = 1;      // Booked appointment

    public const PRIORITY_NORMAL = 2;    // Standard walk-in

    public const PRIORITY_EMERGENCY = 3; // Emergency / Priority

    protected $fillable = [
        'token_number',
        'daily_sequence',
        'token_date',
        'branch_id',
        'service_id',
        'provider_id',
        'appointment_id',
        'customer_id',
        'customer_name',
        'customer_phone',
        'priority',
        'counter_number',
        'status',
        'called_at',
        'serving_start_at',
        'serving_end_at',
        'wait_time_minutes',
        'service_time_minutes',
        'recall_count',
    ];

    protected function casts(): array
    {
        return [
            'token_date' => 'date',
            'daily_sequence' => 'integer',
            'priority' => 'integer',
            'wait_time_minutes' => 'integer',
            'service_time_minutes' => 'integer',
            'recall_count' => 'integer',
            'called_at' => 'datetime',
            'serving_start_at' => 'datetime',
            'serving_end_at' => 'datetime',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(ServiceProvider::class, 'provider_id');
    }

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function statusHistories(): HasMany
    {
        return $this->hasMany(QueueStatusHistory::class)->orderBy('created_at', 'asc');
    }

    public function scopeForToday($query)
    {
        return $query->whereDate('token_date', now()->toDateString());
    }

    public function scopeForBranch($query, $branchId)
    {
        return $query->where('branch_id', $branchId);
    }

    public function scopeWaiting($query)
    {
        return $query->where('status', self::STATUS_WAITING);
    }

    public function scopeServing($query)
    {
        return $query->where('status', self::STATUS_SERVING);
    }
}
