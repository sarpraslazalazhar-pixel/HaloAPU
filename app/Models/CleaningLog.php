<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CleaningLog extends Model
{
    public const STATUS_IN_PROGRESS = 'in_progress';

    public const STATUS_ON_TIME = 'completed_on_time';

    public const STATUS_LATE = 'completed_late';

    public const STATUS_MISSED = 'missed';

    public const LATE_PAST_DEADLINE = 'past_deadline';

    public const LATE_EXCEEDED_DURATION = 'exceeded_max_duration';

    public const LATE_BOTH = 'both';

    public const DATETIME_FORMAT = 'Y-m-d H:i:s';

    protected $fillable = [
        'cleaning_schedule_id',
        'cleaning_area_id',
        'ob_admin_id',
        'scheduled_date',
        'client_submission_id',
        'scanned_at',
        'completed_at',
        'duration_seconds',
        'status',
        'late_reason',
        'notes',
        'is_offline_submission',
        'synced_at',
    ];

    protected function casts(): array
    {
        return [
            'scheduled_date' => 'date:Y-m-d',
            'scanned_at' => 'datetime',
            'completed_at' => 'datetime',
            'synced_at' => 'datetime',
            'duration_seconds' => 'integer',
            'is_offline_submission' => 'boolean',
        ];
    }

    public function isCompleted(): bool
    {
        return in_array($this->status, [self::STATUS_ON_TIME, self::STATUS_LATE], true);
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(CleaningSchedule::class, 'cleaning_schedule_id')->withTrashed();
    }

    public function area(): BelongsTo
    {
        return $this->belongsTo(CleaningArea::class, 'cleaning_area_id')->withTrashed();
    }

    public function obAdmin(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'ob_admin_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(CleaningLogItem::class);
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(CleaningLogAttachment::class);
    }
}
