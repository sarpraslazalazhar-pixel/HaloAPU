<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CleaningLogItem extends Model
{
    protected $fillable = [
        'cleaning_log_id',
        'cleaning_task_id',
        'is_checked',
        'checked_at',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'is_checked' => 'boolean',
            'checked_at' => 'datetime',
        ];
    }

    public function log(): BelongsTo
    {
        return $this->belongsTo(CleaningLog::class, 'cleaning_log_id');
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(CleaningTask::class, 'cleaning_task_id')->withTrashed();
    }
}
