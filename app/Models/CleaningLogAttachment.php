<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class CleaningLogAttachment extends Model
{
    protected $fillable = [
        'cleaning_log_id',
        'cleaning_task_id',
        'disk',
        'file_path',
        'original_name',
        'mime_type',
        'size_bytes',
        'width',
        'height',
        'captured_at',
        'uploaded_by_admin_id',
    ];

    protected function casts(): array
    {
        return [
            'captured_at' => 'datetime',
            'size_bytes' => 'integer',
            'width' => 'integer',
            'height' => 'integer',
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

    public function existsOnDisk(): bool
    {
        return Storage::disk($this->disk)->exists($this->file_path);
    }
}
