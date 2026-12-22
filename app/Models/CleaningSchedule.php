<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class CleaningSchedule extends Model
{
    use SoftDeletes;

    public const FREQ_DAILY = 'daily';

    public const FREQ_WEEKLY = 'weekly';

    public const FREQ_MONTHLY = 'monthly';

    protected $fillable = [
        'cleaning_area_id',
        'title',
        'frequency',
        'days_of_week',
        'days_of_month',
        'start_time',
        'deadline_time',
        'max_duration_minutes',
        'assigned_admin_id',
        'is_active',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'days_of_week' => 'array',
            'days_of_month' => 'array',
            'max_duration_minutes' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    public function area(): BelongsTo
    {
        return $this->belongsTo(CleaningArea::class, 'cleaning_area_id');
    }

    public function assignedAdmin(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'assigned_admin_id');
    }

    public function scheduleTasks(): HasMany
    {
        return $this->hasMany(CleaningScheduleTask::class)->orderBy('sort_order')->orderBy('id');
    }

    public function tasks(): BelongsToMany
    {
        return $this->belongsToMany(CleaningTask::class, 'cleaning_schedule_tasks')
            ->withPivot(['sort_order', 'is_required'])
            ->orderBy('cleaning_schedule_tasks.sort_order')
            ->orderBy('cleaning_schedule_tasks.id');
    }

    public function logs(): HasMany
    {
        return $this->hasMany(CleaningLog::class);
    }

    public function isActiveOnDate(Carbon $date): bool
    {
        if (! $this->is_active) {
            return false;
        }

        return match ($this->frequency) {
            self::FREQ_WEEKLY => in_array($date->dayOfWeekIso, array_map('intval', $this->days_of_week ?? []), true),
            self::FREQ_MONTHLY => in_array($date->day, array_map('intval', $this->days_of_month ?? []), true),
            default => true,
        };
    }

    /**
     * Jendela waktu jadwal pada tanggal tertentu. Bila deadline <= start,
     * deadline dianggap jatuh di hari berikutnya (shift melewati tengah malam).
     *
     * @return array{start: Carbon, deadline: Carbon}
     */
    public function windowFor(Carbon $date): array
    {
        $tz = (string) config('app.timezone', 'Asia/Jakarta');
        $day = $date->copy()->timezone($tz)->startOfDay();

        $start = $day->copy()->setTimeFromTimeString((string) $this->start_time);
        $deadline = $day->copy()->setTimeFromTimeString((string) $this->deadline_time);

        if ($deadline->lessThanOrEqualTo($start)) {
            $deadline->addDay();
        }

        return ['start' => $start, 'deadline' => $deadline];
    }
}
